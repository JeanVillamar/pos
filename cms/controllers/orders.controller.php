<?php
require_once 'xml.controller.php';
require_once 'apiclient.controller.php';
require_once 'csrf.controller.php';
require_once 'secuencialreuse.controller.php';
require_once 'documentrecipient.controller.php';
require_once 'orderlock.controller.php';
require_once 'ordertotals.controller.php';
require_once 'checkoutguard.controller.php';
require_once 'stockguard.controller.php';
require_once 'sriworker.controller.php';
// en /controllers/OrdenesController.php
require_once __DIR__ . '/../GeneratePDFfromXML/FacturaXMLParser.php';
require_once __DIR__ . '/../GeneratePDFfromXML/FacturaPDFGenerator.php';
require_once __DIR__ . '/../GeneratePDFfromXML/facturapdf.php';

class OrdersController
{

	/*=============================================
    Gestionar Órdenes
    =============================================*/
	public function manageOrder()
	{

		if (!isset($_POST["idOrderPay"])) return;

		if (!CsrfController::validate($_POST["csrf_token"] ?? null)) {
			$this->outputError("Sesión expirada o solicitud inválida. Refresca la página e intenta de nuevo.");
			return;
		}

		// Iniciar preloader y alerta de carga
		echo '<script>
                fncMatPreloader("on");
                fncSweetAlert("loading", "Procesando la orden...", "");
              </script>';



		// Serialize payment per order. The order/sales/invoice state is read only
		// AFTER the lock is held, so a concurrent request sees the final state
		// (already Completada, or the sequential reserved by the first request).
		// One canonical id for the lock AND every later API call ("42" == "042")
		$idOrder = OrderLock::normalizeId($_POST["idOrderPay"]);
		if ($idOrder === null) {
			$this->outputError("Orden inválida.");
			return;
		}
		$_POST["idOrderPay"] = $idOrder;

		$lock = OrderLock::acquire($idOrder);
		if ($lock === null) {
			$this->outputError("La orden se está procesando, intente de nuevo.");
			return;
		}

		try {
			$this->payOrder();
		} finally {
			foreach ($this->stockLocks as $stockLock) {
				OrderLock::release($stockLock);
			}
			OrderLock::release($lock);
		}
	}

	// Products being sold: nobody else sells them until their lines are completed
	private $stockLocks = [];

	// Payment/invoicing body; must only run while holding the OrderLock
	private function payOrder()
	{
		// Obtener las ventas relacionadas a la orden
		$salesResponse = ApiClient::get(
			"relations?rel=sales,orders&type=sale,order&linkTo=id_order_sale&equalTo=" . ApiUrl::int($_POST["idOrderPay"]) . "&select=*"
		);

		if ($salesResponse->status !== 200) {
			$this->outputError("Error al obtener las ventas");
			return;
		}

		$salesResults = $salesResponse->results;

		// Idempotencia: un doble envío o una recarga no debe volver a cobrar ni facturar
		if (($salesResults[0]->status_order ?? "") === "Completada") {
			$this->outputError("La orden ya fue cobrada.");
			return;
		}

		// Another register may have sold the last units since the products were added
		$shortage = StockGuard::shortageOfOrder($salesResults, $this->stockLocks);
		if ($shortage !== null) {
			$this->outputError(pos_html($shortage) . " Ajuste la orden o registre la compra del producto.");
			return;
		}

		// Never charge or invoice browser-supplied money: rebuild every line subtotal and the
		// order totals from the products' authoritative data (under the OrderLock), then
		// reload the order so the invoice XML and the payment use the corrected values.
		$totals = OrderTotals::recompute($_POST["idOrderPay"], $_SESSION["admin"]->token_admin);
		if ($totals === null) {
			$this->outputError("No se pudo verificar el total de la orden. Revise los productos e intente de nuevo.");
			return;
		}

		// The cashier must have seen this client and this amount: a client update lost to a busy lock,
		// or a price change since the screen loaded, stops here instead of charging something else
		$mismatch = CheckoutGuard::mismatch(
			$_POST["clientPay"] ?? null,
			$_POST["totalPay"] ?? null,
			$salesResults[0]->id_client_order ?? null,
			(float)$totals["total"]
		);
		if ($mismatch !== null) {
			$this->outputError($mismatch);
			return;
		}

		// Before charging, so the cashier can still choose the buyer
		if (($_POST["clientInvoice"] ?? "") === "yes") {
			$client = ApiClient::get("clients?linkTo=id_client&equalTo=" . ApiUrl::int($salesResults[0]->id_client_order ?? 0));
			$buyer = (new xmlController())->procesarCliente((int)$client->status === 200 ? $client : null);
			$missing = CheckoutGuard::buyerRequired($buyer["tipoIdentificacion"], (float)$totals["total"]);

			if ($missing !== null) {
				$this->outputError($missing);
				return;
			}
		}

		$salesResponse = ApiClient::get(
			"relations?rel=sales,orders&type=sale,order&linkTo=id_order_sale&equalTo=" . ApiUrl::int($_POST["idOrderPay"]) . "&select=*"
		);

		if ($salesResponse->status !== 200) {
			$this->outputError("Error al obtener las ventas");
			return;
		}

		$salesResults = $salesResponse->results;
		$countSales = 0;
		$arrayProducts = [];
		$totalSales = count($salesResults);
		$withInvoice = isset($_POST["clientInvoice"]) && $_POST["clientInvoice"] == "yes";

		// Procesar cada venta
		foreach ($salesResults as $sale) {
			// Con factura, las ventas se completan recién después de firmar el XML
			// (ver processInvoice); así un fallo de firma nunca deja ventas "Completada".
			if ($withInvoice || $this->completeSale($sale)) {
				$countSales++;

				// Recuperar información del producto
				$productResponse = ApiClient::get(
					"products?linkTo=id_product&equalTo=" . $sale->id_product_sale
				);
				if ($productResponse->status === 200) {
					$product = $productResponse->results[0];
					$id_product = $product->id_product;
					$arrayProducts[$id_product] = [
						"id_product"      => $id_product,
						"sku_product"     => $product->sku_product,
						"title_product"   => urldecode($product->title_product),
						"discount_product" => $product->discount_product,
						"tax_product"     => $product->tax_product,
						"unit_product"    => $product->unit_product
					];
				}
			}

			// Al terminar de procesar todas las ventas, si aplica, generar factura
			if ($countSales === $totalSales) {
				if ($withInvoice) {
					$this->processInvoice($salesResponse, $arrayProducts, $client);
					// Actualizar la orden
					$orderUpdated = $this->updateOrder($_POST["idOrderPay"], [
						"method_order"   => $_POST["methodPay"],
						"transfer_order" => $_POST["transferPay"],
						"status_order"   => "Completada"
					]);

					if (!$orderUpdated) {
						$this->outputError("Error al procesar la orden");
						exit;
					} else {
						$print = CurlController::ticketPrintLocal($_POST["idOrderPay"], $_SESSION['admin']->name_admin);
					}
				} else {
					// Si no se requiere factura, simplemente actualizar el estado de la orden

					// Actualizar la orden
					$orderUpdated = $this->updateOrder($_POST["idOrderPay"], [
						"method_order"   => $_POST["methodPay"],
						"transfer_order" => $_POST["transferPay"],
						"status_order"   => "Completada",
						
					]);
					}

					// Dar respuesta exitosa al vendedor
					$this->outputSuccess($salesResults[0]->transaction_order);
				}
			}
		}

	// Actualiza la orden a través de la API
	private function updateOrder($idOrder, $fieldsData)
	{
		$url = "orders?id=" . $idOrder . "&nameId=id_order&token=" . $_SESSION["admin"]->token_admin . "&table=admins&suffix=admin";
		$response = ApiClient::put($url, $fieldsData);
		return ($response->status === 200);
	}

	// Completes a line with the buyer and the date of its order: they may have changed, or be
	// from another day, since the product was added. The reports add up both tables
	private function completeSale($sale)
	{
		$url = "sales?id=" . (int)$sale->id_sale . "&nameId=id_sale&token=" . $_SESSION["admin"]->token_admin . "&table=admins&suffix=admin";
		$response = ApiClient::put($url, [
			"status_sale" => "Completada",
			"id_client_sale" => (int)$sale->id_client_order,
			"date_created_sale" => $sale->date_created_order
		]);
		return ($response->status === 200);
	}

	// Actualiza el estado de una venta
	private function updateSaleStatus($idSale, $status)
	{
		$url = "sales?id=" . $idSale . "&nameId=id_sale&token=" . $_SESSION["admin"]->token_admin . "&table=admins&suffix=admin";
		$response = ApiClient::put($url, ["status_sale" => $status]);
		return ($response->status === 200);
	}

	/*=============================================
	Si la factura falla, las ventas vuelven a Pendiente para que
	la orden pendiente siga siendo editable (quitar líneas, reintentar).
	=============================================*/
	private function failInvoice($salesResponse, $message)
	{
		foreach ($salesResponse->results as $sale) {
			$this->updateSaleStatus($sale->id_sale, "Pendiente");
		}

		$this->outputError($message);
		exit;
	}

	// Estados de las facturas ya registradas para la orden (vacío si no hay ninguna)
	private function invoiceStatuses($idOrder)
	{
		$response = ApiClient::get("invoices?linkTo=id_order_invoce&equalTo=" . ApiUrl::int($idOrder) . "&select=status_invoice,last_error_invoice");
		if ($response->status === 404) {
			return [];
		}
		if ($response->status !== 200) {
			// No se pudo comprobar: valor no reutilizable
			return ["UNKNOWN"];
		}
		return array_map(function ($row) {
			// a DEVUELTA still in flight (no SRI answer / key registered) is not reusable
			return SecuencialReuse::statusForReuse($row->status_invoice, $row->last_error_invoice ?? "");
		}, $response->results);
	}

	private function processInvoice($salesResponse, $arrayProducts, $clientsResponse)
	{
		$xmlController = new xmlController();

		// Obtener información de la oficina
		$officesResponse = ApiClient::get(
			"offices?select=*&linkTo=id_office&equalTo=" . $_SESSION["admin"]->id_office_admin
		);
		if ($officesResponse->status !== 200) {
			$this->failInvoice($salesResponse, "Error obteniendo información de la oficina");
		}

		// The client already checked by payOrder(): reading it again could bring another one
		if ($clientsResponse->status !== 200) {
			$this->failInvoice($salesResponse, "Error obteniendo información del cliente");
		}

		// Obtener secuencial: reutilizar el ya reservado para esta orden si es seguro
		$idOrder = $_POST["idOrderPay"];
		$estab = SecuencialReuse::establishment($officesResponse->results[0]);
		if ($estab === null) {
			$this->failInvoice($salesResponse, "La sucursal no tiene número de establecimiento (Id Local)");
		}
		$pto   = $_SESSION["admin"]->cash_admin;

		$siguienteSecuencialFormateado = SecuencialReuse::reusable(
			$salesResponse->results[0]->secuencial_order ?? null,
			$this->invoiceStatuses($idOrder),
			$estab,
			$pto
		);

		if ($siguienteSecuencialFormateado === null) {
			$secuencialFields = [
				"oficina_secuencial" => $estab,
				"caja_secuencial"    => $pto,
				"office_secuencial"  => $officesResponse->results[0]->id_office
			];
			$secuencialResponse = ApiClient::post("secuencials", $secuencialFields);
			if (!isset($secuencialResponse->status) || $secuencialResponse->status !== 200 || !isset($secuencialResponse->results)) {
				$this->failInvoice($salesResponse, "Error secuencial no obtenido");
			}
			$siguienteSecuencial = $secuencialResponse->results;
			$siguienteSecuencialFormateado = str_pad($siguienteSecuencial, 9, "0", STR_PAD_LEFT);

			// Guardar el número reservado en la orden para reutilizarlo si hay que reintentar
			if (!$this->updateOrder($idOrder, ["secuencial_order" => SecuencialReuse::format($estab, $pto, $siguienteSecuencial)])) {
				$this->failInvoice($salesResponse, "Error guardando el secuencial de la orden");
			}
		}

		/*=============================================
		Parte RÁPIDA (síncrona): generar XML y firmarlo localmente.
		La parte LENTA (SRI, PDF, correo) se delega a un worker en
		segundo plano para no hacer esperar al cajero.
		=============================================*/
		try {

			$xmlGenerado = $xmlController->generarXMLComprobante(
				$salesResponse,
				$officesResponse,
				'./xml/facturas_no_firmadas',
				$arrayProducts,
				$clientsResponse,
				$siguienteSecuencialFormateado
			);
			if (!$xmlGenerado) {
				throw new Exception("No se pudo generar el XML de comprobante");
			}
			$archivoFirmado = $xmlController->firmarXML($xmlGenerado['numeroFactura'], $xmlGenerado['ruc'], $officesResponse->results[0]->id_office);

			// El XML ya está firmado: recién ahora se completan las ventas
			foreach ($salesResponse->results as $sale) {
				if (!$this->completeSale($sale)) {
					throw new Exception("No se pudo completar la venta " . $sale->id_sale);
				}
			}

			/*=============================================
			Registrar la factura con estado PENDIENTE
			(el worker la irá actualizando: AUTORIZADO / DEVUELTA / ERROR)
			=============================================*/
			$invoiceFields = [
				"id_order_invoce"      => $_POST["idOrderPay"],
				// decides the email account, even if the order is deleted later
				"id_office_invoice"    => (int)$officesResponse->results[0]->id_office,
				"access_key_invoice"   => $xmlGenerado['claveAcceso'],
				"status_invoice"       => "PENDIENTE",
				// retries deliver to the buyer this document was signed for
				"recipient_email_invoice" => DocumentRecipient::normalize($clientsResponse->results[0]->email_client ?? ""),
				"date_created_invoice" => date("Y-m-d")
			];
			$insertResponse = ApiClient::post(
				"invoices?token=" . $_SESSION["admin"]->token_admin . "&table=admins&suffix=admin",
				$invoiceFields
			);

			// Nothing has been sent to the SRI yet (only the worker does that), so on
			// failure the stored sequential stays reusable: no document with this number
			// exists outside this server. Do not launch the worker without the row.
			if (!SecuencialReuse::invoiceInsertConfirmed($insertResponse)) {
				throw new Exception("No se pudo registrar la factura");
			}

			/*=============================================
			Lanzar el worker en segundo plano
			=============================================*/
			$emailCliente = DocumentRecipient::normalize($clientsResponse->results[0]->email_client ?? "");
			$emailEmisor  = $_SESSION["admin"]->email_office ?? "";

			$this->lanzarWorkerFactura(
				$archivoFirmado,
				$xmlGenerado['claveAcceso'],
				$emailCliente,
				$emailEmisor
			);

			echo '<div class="alert alert-success mt-3 p-3 rounded">
					Factura ' . $xmlGenerado['numeroFactura'] . ' firmada.
					La autorización del SRI y el envío al cliente se completan en segundo plano.
				  </div>';

		} catch (Exception $e) {
			// Si hubo error en generar o firmar el XML, se cancela el proceso
			$this->failInvoice($salesResponse, "Error al procesar factura: " . $e->getMessage());
		}
	}

	/*=============================================
	Ejecuta el worker de facturación sin bloquear la respuesta.
	Compatible con macOS/Linux (&) y Windows (start /B).
	=============================================*/
	private function lanzarWorkerFactura($rutaFirmado, $claveAcceso, $emailCliente, $emailEmisor)
	{
		SriWorker::launch($rutaFirmado, $claveAcceso, $emailCliente, $emailEmisor);
	}

	// Función para mostrar errores de forma consistente
	private function outputError($message)
	{
		echo '<div class="alert alert-danger mt-3 p-3 rounded alertPos">' . $message . '</div>
	          <script>
	            fncMatPreloader("off");
	            fncFormatInputs();
	          </script>';
	}

	private function outputSuccess($transactionOrder)
	{
		$message = json_encode("La orden #" . $transactionOrder . " ha sido completada con éxito");

		echo '<script>
			(function(){
				function fallbackResetPosOrder(){
					if (window.jQuery) {
						$("#modalPayMethod").modal("hide");
						$("#orderHeader").attr("mode", "off").attr("idOrder", "").removeClass("backColor").addClass("bg-light");
						$("#orderHeader h6").html("Orden # 0000000000");
						$(".removeOrder").attr("idOrder", "");
						$("#cleanListProduct").attr("idOrder", "").addClass("d-none");
						$("#addClient").addClass("d-none");
						$("#clientList").val("").trigger("change.select2");
						$("#addProduct").html("");
						$("#countProduct").html("0").removeClass("backColor").addClass("bg-light");
						$("#subtotal").attr("subtotal", "0.00").html("$ 0.00");
						$("#discount").attr("discount", "0.00").html("$ 0.00");
						$("#tax").attr("tax", "0.00").html("$ 0.00");
						$("#granTotal").removeClass("backColor bg-blue").addClass("bg-light");
						$("#granTotal span").attr("granTotal", "0.00").html("$ 0.00");
						$("#payMethods").hide();
						$("#idOrderPay, #methodPay, #transferPay, #cashPay, #returnPay, #idTransferPay").val("");
						$("#clientInvoice").prop("checked", false);
						return;
					}

					var addProduct = document.getElementById("addProduct");
					if (addProduct) addProduct.innerHTML = "";

					var orderHeader = document.getElementById("orderHeader");
					if (orderHeader) {
						orderHeader.setAttribute("mode", "off");
						orderHeader.setAttribute("idOrder", "");
						orderHeader.classList.remove("backColor");
						orderHeader.classList.add("bg-light");
						var title = orderHeader.querySelector("h6");
						if (title) title.textContent = "Orden # 0000000000";
					}
				}

				function cleanCompletedOrder(){
					if (typeof fncMatPreloader === "function") fncMatPreloader("off");

					if (typeof resetPosOrder === "function") {
						resetPosOrder();
					} else {
						fallbackResetPosOrder();
					}

					if (typeof fncSweetAlert === "function") {
						fncSweetAlert("success", ' . $message . ', "");
					}
					if (typeof fncFormatInputs === "function") fncFormatInputs();
				}

				if (document.readyState === "loading") {
					document.addEventListener("DOMContentLoaded", cleanCompletedOrder);
				} else {
					cleanCompletedOrder();
				}
			})();
		</script>';
	}
	}
