<?php

/*=============================================
SRI document types handled by the electronic pipeline.

  01 factura        -> table invoices,     columns *_invoice
  04 nota de crédito -> table credit_notes, columns *_credit_note

The type is read from the access key (positions 9-10, "tipo de comprobante"),
so the shared worker/reprocessor code only needs the key to know which table,
columns and file names apply. Pure functions, unit tested.
=============================================*/
class SriDocument
{
	const INVOICE     = "01";
	const CREDIT_NOTE = "04";

	const META = array(
		"01" => array("table" => "invoices",     "suffix" => "invoice",     "id" => "id_invoice",     "label" => "Factura"),
		"04" => array("table" => "credit_notes", "suffix" => "credit_note", "id" => "id_credit_note", "label" => "Nota de crédito")
	);

	/*=============================================
	Document type of a 49-digit access key, null when unknown
	=============================================*/
	public static function typeOfKey($key): ?string
	{
		if (!is_string($key) || !preg_match('/^\d{49}$/', $key)) {
			return null;
		}

		$type = substr($key, 8, 2);

		return isset(self::META[$type]) ? $type : null;
	}

	public static function meta(string $type): array
	{
		return self::META[$type];
	}

	/*=============================================
	"status_invoice" -> "status_credit_note" for the table of $type
	=============================================*/
	public static function column(string $invoiceColumn, string $type): string
	{
		if ($type === self::INVOICE) {
			return $invoiceColumn;
		}

		if ($invoiceColumn === "id_order_invoce") {
			// the invoices table spells its order column "id_order_invoce"
			return "id_order_" . self::META[$type]["suffix"];
		}

		return preg_replace('/_invoice$/', "_" . self::META[$type]["suffix"], $invoiceColumn);
	}

	/*=============================================
	Field names written with the invoice suffix -> the columns of the document table
	=============================================*/
	public static function translateFields(array $fields, string $type): array
	{
		$out = array();

		foreach ($fields as $name => $value) {
			$out[self::column((string)$name, $type)] = $value;
		}

		return $out;
	}

	/*=============================================
	Fields to store with a definitive rejection. A credit note also gets
	effects_pending in the SAME update, so its stock/cash reversal is durably
	discoverable even if the worker stops before undoing it (the flag is cleared
	once the reversal completes). Invoices have no local effects to undo.
	=============================================*/
	public static function rejectionFields($key, array $fields): array
	{
		if (self::typeOfKey($key) === self::CREDIT_NOTE) {
			$fields["effects_pending_invoice"] = 1;
		}

		return $fields;
	}

	/*=============================================
	A credit_notes row with the invoice column names (what InvoiceRetry and the
	reprocessor read), plus doc_type. Invoice rows pass through unchanged.
	=============================================*/
	public static function normalizeRow(array $row, string $type): array
	{
		if ($type === self::INVOICE) {
			$row["doc_type"] = $type;
			return $row;
		}

		$suffix = "_" . self::META[$type]["suffix"];
		$out = array("doc_type" => $type);

		foreach ($row as $name => $value) {
			if ($name === "id_order" . $suffix) {
				// the invoices column is spelled id_order_invoce
				$out["id_order_invoce"] = $value;
			} elseif (substr($name, -strlen($suffix)) === $suffix) {
				$out[substr($name, 0, -strlen($suffix)) . "_invoice"] = $value;
			} else {
				$out[$name] = $value;
			}
		}

		return $out;
	}

	/*=============================================
	File names of the XML in cms/xml/facturas_no_firmadas and cms/xml/firmados.
	Invoices keep their historical "<estab><pto><secuencial>.xml"; other
	documents are prefixed with their codDoc so numbers never collide
	(invoice 001-001-000000001 and credit note 001-001-000000001 coexist).
	=============================================*/
	public static function unsignedFilename(string $type, $estab, $pto, $secuencial): string
	{
		$number = $estab . $pto . $secuencial;

		return $type === self::INVOICE ? $number . ".xml" : $type . "-" . $number . ".xml";
	}

	public static function signedFilename($key): ?string
	{
		$type = self::typeOfKey($key);

		if ($type === null) {
			return null;
		}

		return "firmado_" . self::unsignedFilename($type, substr($key, 24, 3), substr($key, 27, 3), substr($key, 30, 9));
	}

	/*=============================================
	"estab-pto-secuencial" of the document an access key belongs to
	(what numDocModificado carries for the modified invoice)
	=============================================*/
	public static function documentNumber($key): ?string
	{
		if (self::typeOfKey($key) === null) {
			return null;
		}

		return substr($key, 24, 3) . "-" . substr($key, 27, 3) . "-" . substr($key, 30, 9);
	}
}
