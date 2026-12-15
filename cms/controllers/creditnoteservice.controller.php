<?php

require_once __DIR__ . '/apiclient.controller.php';
require_once __DIR__ . '/orderlock.controller.php';
require_once __DIR__ . '/creditnote.controller.php';
require_once __DIR__ . '/creditstock.controller.php';
require_once __DIR__ . '/sriworker.controller.php';
require_once __DIR__ . '/sridocument.controller.php';
require_once __DIR__ . '/xml.controller.php';
require_once __DIR__ . '/documentrecipient.controller.php';
require_once __DIR__ . '/invoiceretry.controller.php';
require_once __DIR__ . '/cashrefund.controller.php';

/*=============================================
Issues electronic credit notes against AUTORIZADO invoices.

Effects (decision, see PRODUCCION.md): stock and cash move when the credit note
is CREATED (that is when the customer physically hands the goods back and gets
the money), not when the SRI authorizes it, and they are reversed automatically
if the SRI definitively rejects the note (NO AUTORIZADO / DEVUELTA for content):
  - stock: derived (purchases - sales + credited notes that still count)
  - caja:  one row in `bills` (gastos) for EVERY refund, carrying the refund method
           chosen by the admin (efectivo, tarjeta, transferencia); deleted again on
           rejection. Only efectivo rows reduce the expected cash of the caja close
           (see CashRefund); the others are listed in its report.

Everything runs under the per-order OrderLock, the same lock payment uses.
=============================================*/
class CreditNoteService
{
	// Status while items and cash link are being written (see InvoiceRetry::CREATING_STATUS)
	const CREATING_STATUS = InvoiceRetry::CREATING_STATUS;

	// A note still CREANDO after this long was abandoned by a crashed request
	const STALE_CREATION_SECONDS = 900;

	public static function isStaleCreation($note, int $now): bool
	{
		if (InvoiceRetry::normalizeStatus($note->status_credit_note ?? "") !== self::CREATING_STATUS) {
			return false;
		}

		$queued = InvoiceRetry::parseUtc($note->queued_at_credit_note ?? null);

		return $queued !== null && $now - $queued > self::STALE_CREATION_SECONDS;
	}

	// The stock-only pass may clear the pending flag only while the note is not rejected
	// (a rejection that arrived meanwhile owns the flag until its reversal completes)
	public static function mayClearAfterRefresh($note): bool
	{
		return $note !== null && !CreditNote::isRejected($note->status_credit_note ?? "", $note->last_error_credit_note ?? "");
	}

	/*=============================================
	Runs $fn while holding the per-access-key lock that facturaProcesar() (the SRI
	worker) holds while it records a rejection and reverses its effects. Returns null
	without running $fn when that lock is busy or cannot be opened, so the caller
	leaves its work for the next pass instead of racing a rejection.
	=============================================*/
	public static function withKeyLock(string $accessKey, callable $fn, ?string $dir = null)
	{
		$dir = $dir ?? dirname(__DIR__) . "/xml/logs";

		if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
			return null;
		}

		$lock = @fopen($dir . "/" . $accessKey . ".lock", "c");

		if (!$lock) {
			return null;
		}

		if (!flock($lock, LOCK_EX | LOCK_NB)) {
			fclose($lock);
			return null;
		}

		try {
			return $fn();
		} finally {
			flock($lock, LOCK_UN);
			fclose($lock);
		}
	}

	/*=============================================
	Only cash sales are refunded from the caja
	=============================================*/
	public static function refundsCash($paymentMethod): bool
	{
		return strtolower(trim((string)$paymentMethod)) === "efectivo";
	}

	// Every refund is recorded in the caja, so every method needs it open
	public static function requiresOpenCaja($method): bool
	{
		return CashRefund::normalize($method, null) !== null;
	}

	public static function billFields(string $method, string $creditNoteNumber, string $invoiceNumber, $total, int $idAdmin, int $idOffice): array
	{
		return array(
			"concept_bill"      => self::billConcept($creditNoteNumber, $invoiceNumber),
			"cost_bill"         => $total,
			"method_bill"       => $method,
			"date_bill"         => date("Y-m-d H:i:s"),
			"id_admin_bill"     => $idAdmin,
			"id_office_bill"    => $idOffice,
			"date_created_bill" => date("Y-m-d"),
		);
	}

	public static function billConcept(string $creditNoteNumber, string $invoiceNumber): string
	{
		return "Nota de crédito " . $creditNoteNumber . " (factura " . $invoiceNumber . ")";
	}

	// Path that finds the cash expense of a note by its concept, which names both documents.
	// The expense is inserted before its id is stored on the note, so this is the only way
	// to rediscover it when the link was never written.
	public static function billLookupPath(string $creditNoteNumber, string $invoiceNumber, int $idOffice): string
	{
		return "bills?linkTo=concept_bill,id_office_bill&equalTo="
			. rawurlencode(self::billConcept($creditNoteNumber, $invoiceNumber)) . "," . $idOffice
			. "&select=id_bill";
	}

	// True once the note left the creation state (the PENDIENTE write committed)
	public static function isPublished($note): bool
	{
		if ($note === null) {
			return false;
		}

		$status = InvoiceRetry::normalizeStatus($note->status_credit_note ?? "");

		return $status !== "" && $status !== self::CREATING_STATUS;
	}

	/*=============================================
	Rejected notes give stock and cash back; any other one only needs its
	stock cache refreshed
	=============================================*/
	public static function pendingEffectsAction($note): string
	{
		return CreditNote::isRejected($note->status_credit_note ?? "", $note->last_error_credit_note ?? "") ? "reverse" : "refresh";
	}

	/*=============================================
	A note whose creation could not be undone completely is marked as rejected
	(it never reached the SRI), so its leftover items stop counting against the
	invoice and in the stock formula, and nothing is retried against it.
	=============================================*/
	public static function incompleteCreationFields(): array
	{
		return array(
			"status_credit_note"     => "NO AUTORIZADO",
			"last_error_credit_note" => "CREACION_INCOMPLETA: la creación falló y no se pudo deshacer por completo",
			// same write: the reversal of whatever was left is discoverable by the sweep
			"effects_pending_credit_note" => 1
		);
	}

	private static function setEffectsPending(int $idNote, bool $pending): bool
	{
		$response = ApiClient::put(
			"credit_notes?id=" . $idNote . "&nameId=id_credit_note&token=no&except=id_credit_note",
			array("effects_pending_credit_note" => $pending ? 1 : 0)
		);

		return $response->status === 200;
	}

	private static function result(int $status, bool $ok, string $message, array $data = array()): array
	{
		return array("status" => $status, "ok" => $ok, "message" => $message, "data" => $data);
	}

	private static function first($response)
	{
		return ($response->status === 200 && !empty($response->results)) ? $response->results[0] : null;
	}

	/*=============================================
	Invoice, order, lines and prior credit notes, validated for this admin.
	Returns ["ok" => true, "ctx" => [...]] or a result() error.
	=============================================*/
	public static function load($idInvoice, $admin): array
	{
		$loaded = self::loadData($idInvoice);

		if (empty($loaded["ok"])) {
			return $loaded;
		}

		$officeAdmin = (int)($admin->id_office_admin ?? 0);

		if ($officeAdmin <= 0) {
			return self::result(403, false, "Seleccione una sucursal antes de emitir una nota de crédito");
		}

		if ((int)$loaded["ctx"]["order"]->id_office_order !== $officeAdmin) {
			return self::result(403, false, "La factura pertenece a otra sucursal");
		}

		return $loaded;
	}

	/*=============================================
	Same data without the per-admin office check (read only: used to show the
	credit state of an invoice in the Facturación table)
	=============================================*/
	public static function loadData($idInvoice): array
	{
		$idInvoice = pos_valid_id($idInvoice);

		if ($idInvoice === null) {
			return self::result(400, false, "Factura inválida");
		}

		$invoice = self::first(ApiClient::get("invoices?linkTo=id_invoice&equalTo=" . $idInvoice));

		if ($invoice === null) {
			return self::result(404, false, "La factura no existe");
		}

		if (!CreditNote::invoiceCanBeCredited($invoice->status_invoice)) {
			return self::result(409, false, "Solo se puede emitir una nota de crédito sobre una factura AUTORIZADA (estado actual: " . $invoice->status_invoice . ")");
		}

		$order = self::first(ApiClient::get("orders?linkTo=id_order&equalTo=" . (int)$invoice->id_order_invoce));

		if ($order === null) {
			return self::result(404, false, "No se encontró la orden de la factura");
		}

		$salesResponse = ApiClient::get("sales?linkTo=id_order_sale&equalTo=" . (int)$order->id_order);

		if ($salesResponse->status !== 200 || empty($salesResponse->results)) {
			return self::result(404, false, "La factura no tiene líneas de venta");
		}

		$products = array();

		foreach ($salesResponse->results as $sale) {
			$idProduct = (int)$sale->id_product_sale;

			if (!isset($products[$idProduct])) {
				$products[$idProduct] = self::first(ApiClient::get("products?linkTo=id_product&equalTo=" . $idProduct));
			}

			if ($products[$idProduct] === null) {
				return self::result(500, false, "No se encontró el producto de la línea " . (int)$sale->id_sale);
			}
		}

		// Tax code and discount come from the XML the SRI authorized, not from the
		// product (which may have changed since), so the credit note mirrors the invoice
		$key = (string)$invoice->access_key_invoice;
		$xml = preg_match('/^\d{49}$/', $key) ? @file_get_contents(__DIR__ . "/../xml/autorizados/" . $key . ".xml") : false;
		$lines = $xml === false ? null : CreditNote::linesFromAuthorizedXml($xml, $salesResponse->results);

		if ($lines === null) {
			return self::result(500, false, "No se pudo leer el XML autorizado de la factura para calcular la nota de crédito");
		}

		// The note names the buyer of the authorized invoice, not the order's current customer
		$buyer = DocumentRecipient::buyerFromAuthorizedXml($xml);

		if ($buyer === null) {
			return self::result(500, false, "No se pudo leer el comprador del XML autorizado de la factura");
		}

		$notes = ApiClient::get("credit_notes?linkTo=id_invoice_credit_note&equalTo=" . $idInvoice);
		$prior = array();

		if ($notes->status === 200) {
			foreach ($notes->results as $note) {
				if (CreditNote::isRejected($note->status_credit_note, $note->last_error_credit_note)) {
					continue;
				}

				$items = ApiClient::get("credit_items?linkTo=id_credit_note_credit_item&equalTo=" . (int)$note->id_credit_note);

				if ($items->status === 200) {
					foreach ($items->results as $item) {
						$prior[] = array(
							"id_sale"  => (int)$item->id_sale_credit_item,
							"qty"      => (int)$item->qty_credit_item,
							"subtotal" => (float)$item->subtotal_credit_item
						);
					}
				} elseif ($items->status !== 404) {
					return self::result(500, false, "No se pudieron leer las notas de crédito anteriores");
				}
			}
		} elseif ($notes->status !== 404) {
			return self::result(500, false, "No se pudieron leer las notas de crédito anteriores");
		}

		return array("ok" => true, "ctx" => array(
			"invoice"  => $invoice,
			"order"    => $order,
			"sales"    => $salesResponse->results,
			"products" => $products,
			"lines"    => $lines,
			"buyer"    => $buyer,
			"prior"    => $prior,
		));
	}

	/*=============================================
	"", PARCIAL or TOTAL for an invoice (badge in Facturación)
	=============================================*/
	public static function creditState($idInvoice): string
	{
		$notes = ApiClient::get("credit_notes?linkTo=id_invoice_credit_note&equalTo=" . (int)$idInvoice . "&select=status_credit_note,last_error_credit_note");

		if ($notes->status !== 200 || empty($notes->results)) {
			return "";
		}

		$counts = false;
		foreach ($notes->results as $note) {
			if (!CreditNote::isRejected($note->status_credit_note, $note->last_error_credit_note)) {
				$counts = true;
			}
		}

		if (!$counts) {
			return "";
		}

		$loaded = self::loadData($idInvoice);

		return empty($loaded["ok"]) ? "" : CreditNote::creditState($loaded["ctx"]["lines"], $loaded["ctx"]["prior"]);
	}

	/*=============================================
	Lines of the invoice with what can still be credited (for the modal)
	=============================================*/
	public static function describe($idInvoice, $admin): array
	{
		$loaded = self::load($idInvoice, $admin);

		if (empty($loaded["ok"])) {
			return $loaded;
		}

		$ctx = $loaded["ctx"];
		$left = CreditNote::creditableQuantities($ctx["lines"], $ctx["prior"]);
		$lines = array();

		foreach ($ctx["lines"] as $idSale => $line) {
			$product = $ctx["products"][$line["id_product"]];
			$lines[] = array(
				"id_sale"   => $idSale,
				"sku"       => urldecode((string)$product->sku_product),
				"title"     => urldecode((string)$product->title_product),
				"invoiced"  => $line["qty"],
				"remaining" => $left[$idSale],
				"unit"      => round(pos_unit_price($line["subtotal"], $line["qty"], $line["discount"]), 2),
				"discount"  => $line["discount"],
			);
		}

		return self::result(200, true, "ok", array(
			"invoice" => SriDocument::documentNumber($ctx["invoice"]->access_key_invoice),
			"lines"   => $lines,
			// pre-selected refund method: how the invoice was paid, else efectivo
			"refund_method" => CashRefund::normalize("", $ctx["order"]->method_order ?? null),
		));
	}

	/*=============================================
	Server-side totals of a requested credit (the browser's numbers are never used)
	=============================================*/
	public static function preview($idInvoice, array $requested, $admin): array
	{
		$loaded = self::load($idInvoice, $admin);

		if (empty($loaded["ok"])) {
			return $loaded;
		}

		$plan = CreditNote::plan($loaded["ctx"]["lines"], $loaded["ctx"]["prior"], $requested);

		if (empty($plan["ok"])) {
			return self::result(422, false, $plan["message"]);
		}

		return self::result(200, true, "ok", array("totals" => array(
			"subtotal" => $plan["totals"]["subtotal"],
			"tax"      => $plan["totals"]["tax"],
			"total"    => $plan["totals"]["total"],
		)));
	}

	/*=============================================
	Create, sign and queue a credit note. $requested = [id_sale => qty].
	=============================================*/
	public static function create($idInvoice, $motive, array $requested, $admin, $refundMethod = ""): array
	{
		$motive = CreditNote::cleanMotive($motive);

		if ($motive === null) {
			return self::result(400, false, "El motivo es obligatorio (máximo " . CreditNote::MOTIVE_MAX . " caracteres)");
		}

		$idInvoice = pos_valid_id($idInvoice);

		if ($idInvoice === null) {
			return self::result(400, false, "Factura inválida");
		}

		// An explicit method must be allowed; an empty one defaults inside createLocked
		if (trim((string)(is_scalar($refundMethod) ? $refundMethod : "x")) !== "" && CashRefund::normalize($refundMethod, null) === null) {
			return self::result(400, false, "Método de reembolso inválido (use efectivo, tarjeta o transferencia)");
		}

		$first = self::first(ApiClient::get("invoices?linkTo=id_invoice&equalTo=" . $idInvoice . "&select=id_order_invoce"));

		if ($first === null) {
			return self::result(404, false, "La factura no existe");
		}

		$lock = OrderLock::acquire((int)$first->id_order_invoce);

		if ($lock === null) {
			return self::result(423, false, "La orden se está procesando, intente de nuevo");
		}

		try {
			return self::createLocked($idInvoice, $motive, $requested, $admin, $refundMethod);
		} finally {
			OrderLock::release($lock);
		}
	}

	private static function createLocked(int $idInvoice, string $motive, array $requested, $admin, $refundMethod = ""): array
	{
		// State is read only now that the order lock is held
		$loaded = self::load($idInvoice, $admin);

		if (empty($loaded["ok"])) {
			return $loaded;
		}

		$ctx = $loaded["ctx"];
		$plan = CreditNote::plan($ctx["lines"], $ctx["prior"], $requested);

		if (empty($plan["ok"])) {
			return self::result(422, false, $plan["message"]);
		}

		$order = $ctx["order"];
		$invoice = $ctx["invoice"];
		$numDocModificado = SriDocument::documentNumber($invoice->access_key_invoice);

		if ($numDocModificado === null) {
			return self::result(500, false, "La clave de acceso de la factura no es válida");
		}

		$method = CashRefund::normalize($refundMethod, $order->method_order ?? null);

		if ($method === null) {
			return self::result(400, false, "Método de reembolso inválido (use efectivo, tarjeta o transferencia)");
		}

		// Every refund is recorded in the caja, whatever its method
		$caja = ApiClient::get("cashs?linkTo=date_created_cash,status_cash,id_office_cash&equalTo=" . date("Y-m-d") . ",1," . (int)$order->id_office_order . "&select=id_cash");

		if ($caja->status !== 200) {
			return self::result(409, false, "No hay una caja abierta hoy para esta sucursal. Abra la caja antes de emitir la nota de crédito: todo reembolso se registra en la caja.");
		}

		$office = self::first(ApiClient::get("offices?linkTo=id_office&equalTo=" . (int)$order->id_office_order));

		if ($office === null) {
			return self::result(500, false, "No se pudo leer la sucursal de la factura");
		}

		// Recipient: the email stored with the invoice; only a legacy invoice without one
		// falls back to the order's customer, and only while that is still the invoiced buyer
		$client = ApiClient::get("clients?linkTo=id_client&equalTo=" . (int)$order->id_client_order);
		$clientRow = ($client->status === 200 && !empty($client->results)) ? $client->results[0] : null;
		$recipient = DocumentRecipient::resolve(
			$invoice->recipient_email_invoice ?? "",
			$clientRow->email_client ?? "",
			urldecode((string)($clientRow->dni_client ?? "")),
			$ctx["buyer"]["identificacion"]
		);

		$productos = array();
		foreach ($ctx["lines"] as $idSale => $line) {
			$product = $ctx["products"][$line["id_product"]];
			$productos[$idSale] = array("sku" => urldecode((string)$product->sku_product), "title" => urldecode((string)$product->title_product));
		}

		$estab = (int)$office->id_local_office;
		$pto = (int)($admin->cash_admin ?? 1);

		// A local failure after this point burns the number (a gap in the credit note
		// series); nothing is known to the SRI yet, so that is harmless.
		$secuencial = ApiClient::post("secuencials", array(
			"oficina_secuencial"  => $estab,
			"caja_secuencial"     => $pto,
			"office_secuencial"   => (int)$office->id_office,
			"doc_type_secuencial" => SriDocument::CREDIT_NOTE
		));

		if (!isset($secuencial->status) || $secuencial->status !== 200 || !isset($secuencial->results)) {
			return self::result(500, false, "No se pudo obtener el secuencial de la nota de crédito");
		}

		$secuencialFormateado = str_pad((string)$secuencial->results, 9, "0", STR_PAD_LEFT);

		try {
			$xmlController = new xmlController();
			$generado = $xmlController->generarXMLNotaCredito(array(
				"office"           => json_decode(json_encode($office), true),
				"order"            => json_decode(json_encode($order), true),
				"buyer"            => $ctx["buyer"],
				"email"            => $recipient,
				"plan"             => $plan,
				"motive"           => $motive,
				"secuencial"       => $secuencialFormateado,
				"ptoEmi"           => $pto,
				"numDocModificado" => $numDocModificado,
				"productos"        => $productos,
			), __DIR__ . "/../xml/facturas_no_firmadas");

			$archivoFirmado = $xmlController->firmarXML($generado["numeroFactura"], $generado["ruc"], $office->id_office);
		} catch (Throwable $e) {
			return self::result(500, false, "Error al generar o firmar la nota de crédito: " . $e->getMessage());
		}

		$suffix = "?token=" . $admin->token_admin . "&table=admins&suffix=admin";
		$numero = SriDocument::documentNumber($generado["claveAcceso"]);

		$noteResponse = ApiClient::post("credit_notes" . $suffix, array(
			"id_invoice_credit_note"   => $idInvoice,
			"id_order_credit_note"     => (int)$order->id_order,
			"id_office_credit_note"    => (int)$order->id_office_order,
			"id_admin_credit_note"     => (int)($admin->id_admin ?? 0),
			"secuencial_credit_note"   => $numero,
			"access_key_credit_note"   => $generado["claveAcceso"],
			"status_credit_note"       => self::CREATING_STATUS,
			"recipient_email_credit_note" => $recipient,
			"motive_credit_note"       => $motive,
			"refund_method_credit_note" => $method,
			"subtotal_credit_note"     => $plan["totals"]["subtotal"],
			"tax_credit_note"          => $plan["totals"]["tax"],
			"total_credit_note"        => $plan["totals"]["total"],
			"date_created_credit_note" => date("Y-m-d"),
		));

		$idNote = (int)($noteResponse->results->lastId ?? 0);

		if (!isset($noteResponse->status) || $noteResponse->status !== 200 || $idNote <= 0) {
			return self::result(500, false, "No se pudo registrar la nota de crédito");
		}

		// Past this point a failure must undo what was written (nothing reached the SRI yet)
		$undo = function () use ($idNote) {
			self::undoCreation($idNote);
		};

		foreach ($plan["lines"] as $line) {
			$item = ApiClient::post("credit_items" . $suffix, array(
				"id_credit_note_credit_item" => $idNote,
				"id_sale_credit_item"        => $line["id_sale"],
				"id_product_credit_item"     => $line["id_product"],
				"qty_credit_item"            => $line["qty"],
				"price_credit_item"          => $line["price"],
				"discount_credit_item"       => $line["discount"],
				"subtotal_credit_item"       => $line["subtotal"],
				"tax_code_credit_item"       => $line["tax_code"],
				"tax_credit_item"            => $line["tax"],
				"date_created_credit_item"   => date("Y-m-d"),
			));

			if (!isset($item->status) || $item->status !== 200) {
				$undo();
				return self::result(500, false, "No se pudieron registrar las líneas de la nota de crédito");
			}
		}

		$bill = ApiClient::post("bills" . $suffix, self::billFields($method, $numero, $numDocModificado, $plan["totals"]["total"], (int)($admin->id_admin ?? 0), (int)$order->id_office_order));

		$idBill = (int)($bill->results->lastId ?? 0);

		if (!isset($bill->status) || $bill->status !== 200 || $idBill <= 0) {
			$undo();
			return self::result(500, false, "No se pudo registrar el reembolso en la caja");
		}

		$link = ApiClient::put("credit_notes?id=" . $idNote . "&nameId=id_credit_note&token=no&except=id_credit_note", array("id_bill_credit_note" => $idBill));

		if ($link->status !== 200) {
			$billDeleted = ApiClient::delete("bills?id=" . $idBill . "&nameId=id_bill&token=no&except=id_bill");

			if ($billDeleted->status !== 200) {
				// The egreso stays without a note pointing at it: leave a trace for the cashier
				error_log("credit note " . $idNote . ": egreso " . $idBill . " could not be deleted after a failed link; remove it manually from bills");
			}

			$undo();
			return self::result(500, false, "No se pudo vincular el egreso de caja con la nota de crédito");
		}

		// Items and cash link are complete: only now may the queue see the note
		$ready = ApiClient::put("credit_notes?id=" . $idNote . "&nameId=id_credit_note&token=no&except=id_credit_note", array("status_credit_note" => "PENDIENTE"));

		if ($ready->status !== 200) {
			// The write may have committed with its response lost: a published note can already
			// be in the SRI queue, so it must not be deleted under the worker's feet
			$current = self::first(ApiClient::get("credit_notes?linkTo=id_credit_note&equalTo=" . $idNote));

			if ($current === null) {
				// unknown state: leave it CREANDO, the stale-creation sweep closes it safely.
				// The publication may still have committed, in which case the note is queued and
				// nothing else would refresh its stock: flag it so the effects sweep does (it is
				// idempotent, and the reversal pass owns the flag if the sweep closes the note).
				if (!self::setEffectsPending($idNote, true)) {
					error_log("credit note " . $idNote . ": publication unconfirmed and the pending-effects flag could not be set; run the stock rebuild if it was published");
				}

				return self::result(500, false, "No se pudo confirmar la publicación de la nota de crédito; se revisará automáticamente");
			}

			if (!self::isPublished($current)) {
				$undo();
				return self::result(500, false, "No se pudo publicar la nota de crédito");
			}
		}

		$stockDone = true;

		foreach (array_unique(array_column($plan["lines"], "id_product")) as $idProduct) {
			$stockDone = CreditStock::refresh($idProduct) && $stockDone;
		}

		// The note and the refund exist: an unfinished stock refresh is recorded and
		// finished by the reprocessor (finishPendingEffects), never by re-creating the note
		if (!$stockDone && !self::setEffectsPending($idNote, true)) {
			error_log("credit note " . $idNote . ": stock refresh failed and could not be flagged; run the stock rebuild");
		}

		$emailCliente = $recipient;
		$emailEmisor = (string)($office->email_office ?? "");

		SriWorker::launch($archivoFirmado, $generado["claveAcceso"], $emailCliente, $emailEmisor);

		return self::result(200, true, "Nota de crédito " . $numero . " firmada. La autorización del SRI y el envío al cliente se completan en segundo plano.", array(
			"id"     => $idNote,
			"number" => $numero,
			"total"  => $plan["totals"]["total"],
			"refund_method" => $method,
		));
	}

	/*=============================================
	Undo a creation that failed halfway: the cash effect goes first, then the rows.
	If the expense cannot be reversed the note is kept as rejected with its
	reversal pending (never deleted), so the expense stays discoverable.
	=============================================*/
	private static function undoCreation(int $idNote): bool
	{
		$lookup = ApiClient::get("credit_notes?linkTo=id_credit_note&equalTo=" . $idNote);

		if ($lookup->status === 404) {
			return true;
		}

		$note = self::first($lookup);

		if ($note === null || !self::reverseCash($note)) {
			error_log("credit note " . $idNote . ": cash reversal failed during rollback, note kept as rejected with its reversal pending");
			ApiClient::put(
				"credit_notes?id=" . $idNote . "&nameId=id_credit_note&token=no&except=id_credit_note",
				self::incompleteCreationFields()
			);

			return false;
		}

		return self::deleteNote($idNote);
	}

	/*=============================================
	Delete the cash expense of a note: the linked one and any orphan that was
	inserted but never linked (found by concept). Idempotent.
	=============================================*/
	private static function reverseCash($note): bool
	{
		$ok = true;

		if ((int)($note->id_bill_credit_note ?? 0) > 0) {
			$delete = ApiClient::delete("bills?id=" . (int)$note->id_bill_credit_note . "&nameId=id_bill&token=no&except=id_bill");

			if ($delete->status === 200 || $delete->status === 404) {
				$cleared = ApiClient::put("credit_notes?id=" . (int)$note->id_credit_note . "&nameId=id_credit_note&token=no&except=id_credit_note", array("id_bill_credit_note" => 0));
				$ok = ($cleared->status === 200) && $ok;
			} else {
				$ok = false;
			}
		}

		$invoice = ApiClient::get("invoices?linkTo=id_invoice&equalTo=" . (int)$note->id_invoice_credit_note . "&select=access_key_invoice");
		$invoiceNumber = self::first($invoice) !== null ? SriDocument::documentNumber($invoice->results[0]->access_key_invoice) : null;

		if ($invoiceNumber === null) {
			// Without the invoice number an unlinked expense cannot be looked up: not done
			return false;
		}

		$orphans = ApiClient::get(self::billLookupPath((string)$note->secuencial_credit_note, $invoiceNumber, (int)$note->id_office_credit_note));

		if ($orphans->status === 200) {
			foreach ($orphans->results as $bill) {
				$delete = ApiClient::delete("bills?id=" . (int)$bill->id_bill . "&nameId=id_bill&token=no&except=id_bill");
				$ok = ($delete->status === 200 || $delete->status === 404) && $ok;
			}
		} elseif ($orphans->status !== 404) {
			$ok = false;
		}

		return $ok;
	}

	/*=============================================
	Compensation of a creation that failed halfway. Every lookup and deletion
	is checked; if the cleanup cannot finish, the note is marked as rejected
	(incompleteCreationFields) so what is left never counts.
	=============================================*/
	private static function deleteNote(int $idNote): bool
	{
		$clean = true;
		$items = ApiClient::get("credit_items?linkTo=id_credit_note_credit_item&equalTo=" . $idNote . "&select=id_credit_item");

		if ($items->status === 200) {
			foreach ($items->results as $item) {
				$delete = ApiClient::delete("credit_items?id=" . (int)$item->id_credit_item . "&nameId=id_credit_item&token=no&except=id_credit_item");
				$clean = ($delete->status === 200) && $clean;
			}
		} elseif ($items->status !== 404) {
			$clean = false;
		}

		if ($clean) {
			$delete = ApiClient::delete("credit_notes?id=" . $idNote . "&nameId=id_credit_note&token=no&except=id_credit_note");
			$clean = ($delete->status === 200);
		}

		if (!$clean) {
			error_log("credit note " . $idNote . ": creation rollback incomplete, note marked as rejected");
			ApiClient::put(
				"credit_notes?id=" . $idNote . "&nameId=id_credit_note&token=no&except=id_credit_note",
				self::incompleteCreationFields()
			);
		}

		return $clean;
	}

	/*=============================================
	Undo stock and cash of a credit note the SRI definitively rejected.
	Idempotent (the bill link is cleared once the egreso is deleted); works
	without a session, so the SRI worker can call it.
	=============================================*/
	public static function reverseEffects($accessKey): bool
	{
		$note = self::first(ApiClient::get("credit_notes?linkTo=access_key_credit_note&equalTo=" . urlencode((string)$accessKey)));

		if ($note === null) {
			return false;
		}

		$ok = self::reverseCash($note);

		$items = ApiClient::get("credit_items?linkTo=id_credit_note_credit_item&equalTo=" . (int)$note->id_credit_note . "&select=id_product_credit_item");

		if ($items->status === 200) {
			foreach (array_unique(array_column($items->results, "id_product_credit_item")) as $idProduct) {
				$ok = CreditStock::refresh($idProduct) && $ok;
			}
		} elseif ($items->status !== 404) {
			// A failed lookup is not "no items": the stock still has to be refreshed
			$ok = false;
		}

		// Unfinished work is recorded and retried (finishPendingEffects); a finished
		// one clears an earlier flag
		if (!$ok || (int)($note->effects_pending_credit_note ?? 0) === 1) {
			$written = self::setEffectsPending((int)$note->id_credit_note, !$ok);
			// completion is only real once the flag is cleared
			$ok = $ok && $written;
		}

		return $ok;
	}

	/*=============================================
	Finish the stock/cash effects that an earlier run could not complete
	(effects_pending_credit_note = 1). Idempotent; returns how many notes
	were finished. Called by the reprocessor on every pass.
	=============================================*/
	public static function finishPendingEffects(bool $dryRun = false): array
	{
		$pending = ApiClient::get("credit_notes?linkTo=effects_pending_credit_note&equalTo=1");

		if ($pending->status === 404) {
			return array("found" => 0, "finished" => 0, "failed" => false);
		}

		if ($pending->status !== 200) {
			// not "nothing to do": the caller must report that the sweep did not run
			return array("found" => 0, "finished" => 0, "failed" => true);
		}

		$finished = 0;

		foreach ($pending->results as $note) {
			if ($dryRun) {
				continue;
			}

			if (self::pendingEffectsAction($note) === "reverse") {
				$done = self::reverseEffects($note->access_key_credit_note);
			} else {
				$done = true;
				$items = ApiClient::get("credit_items?linkTo=id_credit_note_credit_item&equalTo=" . (int)$note->id_credit_note . "&select=id_product_credit_item");

				if ($items->status === 200) {
					foreach (array_unique(array_column($items->results, "id_product_credit_item")) as $idProduct) {
						$done = CreditStock::refresh($idProduct) && $done;
					}
				} elseif ($items->status !== 404) {
					$done = false;
				}

				if ($done) {
					// Same per-key lock as the rejection processing: re-read and clear are one step
					// no rejection can interleave with. Busy lock: the flag stays for the next pass.
					$cleared = self::withKeyLock((string)$note->access_key_credit_note, function () use ($note) {
						$fresh = self::first(ApiClient::get("credit_notes?linkTo=id_credit_note&equalTo=" . (int)$note->id_credit_note));

						// rejected meanwhile: leave the flag for the reversal pass
						return self::mayClearAfterRefresh($fresh) && self::setEffectsPending((int)$note->id_credit_note, false);
					});

					$done = $cleared === true;
				}
			}

			if ($done) {
				$finished++;
			}
		}

		return array("found" => count($pending->results), "finished" => $finished, "failed" => false);
	}

	/*=============================================
	Notes whose creation was interrupted (still CREANDO long after): they never
	reached the SRI, so they are closed as rejected with their reversal pending
	in the same write, then reversed. Taken under the order lock so a creation
	still running is never touched.
	=============================================*/
	public static function abandonStaleCreations(bool $dryRun = false, ?int $now = null): array
	{
		$now = $now ?? time();
		$list = ApiClient::get("credit_notes?linkTo=status_credit_note&equalTo=" . rawurlencode(self::CREATING_STATUS));

		if ($list->status === 404) {
			return array("found" => 0, "closed" => 0, "failed" => false);
		}

		if ($list->status !== 200) {
			return array("found" => 0, "closed" => 0, "failed" => true);
		}

		$found = 0;
		$closed = 0;

		foreach ($list->results as $note) {
			if (!self::isStaleCreation($note, $now)) {
				continue;
			}

			$found++;

			if ($dryRun) {
				continue;
			}

			$lock = OrderLock::acquire((int)$note->id_order_credit_note, 1.0);

			if ($lock === null) {
				continue;
			}

			try {
				$fresh = self::first(ApiClient::get("credit_notes?linkTo=id_credit_note&equalTo=" . (int)$note->id_credit_note));

				if ($fresh === null || !self::isStaleCreation($fresh, $now)) {
					continue;
				}

				$put = ApiClient::put(
					"credit_notes?id=" . (int)$fresh->id_credit_note . "&nameId=id_credit_note&token=no&except=id_credit_note",
					array(
						"status_credit_note"          => "NO AUTORIZADO",
						"last_error_credit_note"      => "CREACION_INCOMPLETA: la creación quedó sin terminar",
						"effects_pending_credit_note" => 1
					)
				);

				if ($put->status === 200 && self::reverseEffects($fresh->access_key_credit_note)) {
					$closed++;
				}
			} finally {
				OrderLock::release($lock);
			}
		}

		return array("found" => $found, "closed" => $closed, "failed" => false);
	}
}
