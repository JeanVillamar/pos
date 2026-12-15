<?php

/*=============================================
Notas de crédito: list of the electronic credit notes of the office
(superadmin/admin only). They are issued from Facturación, on an
AUTORIZADO invoice ("Nota de crédito" button).
=============================================*/

require_once "controllers/ajaxguard.controller.php";
require_once "controllers/creditnote.controller.php";
require_once "controllers/escape.helper.php";
require_once "controllers/sridocument.controller.php";

if (AjaxGuard::decide($_SESSION["admin"] ?? null, CreditNote::POLICY) != 200) {

	include "pages/404/404.php";
	return;
}

$idOffice = (int)($_SESSION["admin"]->id_office_admin ?? 0);
$url = "credit_notes?orderBy=id_credit_note&orderMode=DESC&startAt=0&endAt=50";

if ($idOffice > 0) {

	$url = "credit_notes?linkTo=id_office_credit_note&equalTo=" . $idOffice . "&orderBy=id_credit_note&orderMode=DESC&startAt=0&endAt=50";
}

$notes = CurlController::request($url, "GET", array());
$notes = ($notes && $notes->status == 200) ? $notes->results : array();
$invoiceNumbers = array();

?>

<div class="container-fluid py-3 p-lg-4">

	<div class="row">

		<div class="col-12 mb-3">

			<div class="d-lg-flex justify-content-lg-between mt-2">

				<div class="h5 ps-2">Notas de crédito</div>

				<ul class="nav justify-content-lg-end">
					<li class="nav-item"><a class="nav-link py-0 px-0 text-dark" href="/">Inicio</a></li>
					<li class="nav-item ps-3">/</li>
					<li class="nav-item"><a class="nav-link py-0 disabled" href="#">Notas de crédito</a></li>
				</ul>

			</div>

		</div>

		<div class="col-12">

			<div class="card rounded">
				<div class="card-body">

					<p class="text-muted small">
						Para emitir una nota de crédito use el botón <i class="bi bi-receipt"></i> en
						<a href="/facturacion">Facturación</a> (facturas AUTORIZADAS). Se muestran las últimas 50.
					</p>

					<div class="table-responsive">
						<table class="table table-sm align-middle">
							<thead>
								<tr>
									<th>#</th>
									<th>Número</th>
									<th>Factura</th>
									<th>Fecha</th>
									<th>Motivo</th>
									<th class="text-end">Total</th>
									<th>Reembolso</th>
									<th>Estado</th>
									<th class="text-center">Acciones</th>
								</tr>
							</thead>
							<tbody>

								<?php if (empty($notes)): ?>
									<tr><td colspan="9" class="text-center text-muted">Todavía no hay notas de crédito.</td></tr>
								<?php endif ?>

								<?php foreach ($notes as $note): ?>

									<?php

									$idInvoice = (int)$note->id_invoice_credit_note;

									if (!isset($invoiceNumbers[$idInvoice])) {

										$invoice = CurlController::request("invoices?linkTo=id_invoice&equalTo=" . $idInvoice . "&select=access_key_invoice", "GET", array());
										$invoiceNumbers[$idInvoice] = ($invoice && $invoice->status == 200 && !empty($invoice->results))
											? (SriDocument::documentNumber($invoice->results[0]->access_key_invoice) ?? "")
											: "";
									}

									$status = (string)$note->status_credit_note;
									$badge = $status === "AUTORIZADO" ? "bg-success" : (in_array($status, array("NO AUTORIZADO", "DEVUELTA"), true) ? "bg-danger" : "bg-warning text-dark");

									?>

									<tr>
										<td><?php echo (int)$note->id_credit_note ?></td>
										<td><?php echo pos_html($note->secuencial_credit_note) ?></td>
										<td><?php echo pos_html($invoiceNumbers[$idInvoice]) ?></td>
										<td><?php echo pos_html($note->date_created_credit_note) ?></td>
										<td><?php echo pos_html($note->motive_credit_note) ?></td>
										<td class="text-end">$ <?php echo number_format((float)$note->total_credit_note, 2) ?></td>
										<td><?php echo pos_html(ucfirst((string)($note->refund_method_credit_note ?? "")) ?: "—") ?></td>
										<td>
											<span class="badge <?php echo $badge ?>"><?php echo pos_html($status) ?></span>
											<?php if ($status !== "AUTORIZADO" && !empty($note->last_error_credit_note)): ?>
												<div class="small text-muted"><?php echo pos_html(mb_substr($note->last_error_credit_note, 0, 120)) ?></div>
											<?php endif ?>
										</td>
										<td class="text-center">

											<?php if ($status === "AUTORIZADO" && preg_match('/^\d{49}$/', (string)$note->access_key_credit_note)): ?>
												<a href="/xml/PDF/<?php echo pos_html($note->access_key_credit_note) ?>.pdf" target="_blank" rel="noopener" class="btn btn-sm text-danger rounded m-0 p-0 border-0" title="Descargar RIDE (PDF)">
													<i class="bi bi-filetype-pdf"></i>
												</a>
											<?php endif ?>

											<?php if (InvoiceRetry::canResend($status)): ?>
												<button type="button" class="btn btn-sm text-success rounded m-0 p-0 border-0 resendCreditNote" title="Reenviar al SRI" idCreditNote="<?php echo (int)$note->id_credit_note ?>">
													<i class="bi bi-arrow-repeat"></i>
												</button>
											<?php endif ?>

										</td>
									</tr>

								<?php endforeach ?>

							</tbody>
						</table>
					</div>

				</div>
			</div>

		</div>

	</div>

</div>
