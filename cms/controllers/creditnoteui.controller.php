<?php

require_once __DIR__ . '/creditnoteservice.controller.php';

/*=============================================
Credit note controls in the Facturación table (invoices module):
a "NC total/parcial" badge and the "Nota de crédito" button for superadmin/admin
on AUTORIZADO invoices that still have something left to credit.
=============================================*/
class CreditNoteUi
{
	public static function invoiceRowExtras($tableName, $row, $role): string
	{
		if ($tableName !== "invoices" || !in_array($role, array("superadmin", "admin"), true) || !CreditNote::invoiceCanBeCredited($row["status_invoice"] ?? "")) {
			return "";
		}

		$id = (int)$row["id_invoice"];
		$state = CreditNoteService::creditState($id);
		$out = "";

		if ($state !== "") {
			$out .= '<span class="badge ' . ($state === "TOTAL" ? "bg-danger" : "bg-warning text-dark") . ' ms-1" title="Notas de crédito emitidas sobre esta factura">NC '
				. ($state === "TOTAL" ? "total" : "parcial") . '</span>';
		}

		if ($state !== "TOTAL") {
			$out .= '<button type="button" class="btn btn-sm text-primary rounded m-0 p-0 border-0 ms-1 creditNoteBtn" title="Nota de crédito" idInvoice="' . $id . '">'
				. '<i class="bi bi-receipt"></i></button>';
		}

		return $out;
	}
}
