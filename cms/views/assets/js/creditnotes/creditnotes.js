/*=============================================
Credit notes (nota de crédito) — superadmin/admin only.
The modal lists the invoice lines with the quantity still creditable. The
totals shown come from the server (action=preview); the browser never sends money.
=============================================*/

(function () {

	var endpoint = "/ajax/creditnotes.ajax.php";
	var currentInvoice = null;
	var lines = [];
	var previewTimer = null;

	function esc(value) {
		return $("<div>").text(value == null ? "" : value).html();
	}

	function money(value) {
		return "$ " + Number(value || 0).toFixed(2);
	}

	function ensureModal() {

		if ($("#creditNoteModal").length > 0) return;

		$("body").append(
			'<div class="modal fade" id="creditNoteModal" tabindex="-1" aria-hidden="true">' +
			'<div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">' +
			'<div class="modal-header"><h5 class="modal-title">Nota de crédito — factura <span id="ncInvoiceNumber"></span></h5>' +
			'<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>' +
			'<div class="modal-body">' +
			'<div class="mb-3">' +
			'<div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="ncMode" id="ncModeTotal" value="total" checked><label class="form-check-label" for="ncModeTotal">Total (todo lo pendiente)</label></div>' +
			'<div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="ncMode" id="ncModePartial" value="partial"><label class="form-check-label" for="ncModePartial">Parcial</label></div>' +
			'</div>' +
			'<table class="table table-sm align-middle"><thead><tr><th>Producto</th><th class="text-end">Facturado</th><th class="text-end">Disponible</th><th style="width:120px">Devolver</th></tr></thead><tbody id="ncLines"></tbody></table>' +
			'<div class="mb-3"><label for="ncMotive" class="form-label">Motivo (obligatorio)</label>' +
			'<input type="text" class="form-control" id="ncMotive" maxlength="300" placeholder="Ej.: Devolución de producto"></div>' +
			'<div class="mb-3"><label for="ncRefundMethod" class="form-label">Método de reembolso</label>' +
			'<select class="form-select" id="ncRefundMethod"><option value="efectivo">Efectivo</option><option value="tarjeta">Tarjeta</option><option value="transferencia">Transferencia</option></select>' +
			'<div class="form-text">Todo reembolso se registra en la caja del día; solo el efectivo reduce el efectivo esperado del cierre.</div></div>' +
			'<div class="text-end small"><div>Subtotal: <strong id="ncSubtotal">$ 0.00</strong></div><div>IVA: <strong id="ncTax">$ 0.00</strong></div><div class="fs-6">Total a devolver: <strong id="ncTotal">$ 0.00</strong></div>' +
			'<div class="text-muted">Valores calculados por el servidor.</div></div>' +
			'</div>' +
			'<div class="modal-footer"><button type="button" class="btn btn-light rounded" data-bs-dismiss="modal">Cancelar</button>' +
			'<button type="button" class="btn btn-primary rounded" id="ncConfirm">Emitir nota de crédito</button></div>' +
			'</div></div></div>'
		);
	}

	function post(data, onOk, onFail) {

		$.ajax({
			url: endpoint,
			method: "POST",
			data: data,
			dataType: "json",
			success: onOk,
			error: function (xhr) {
				var msg = (xhr.responseJSON && (xhr.responseJSON.message || xhr.responseJSON.error)) || "No se pudo completar la operación";
				if (onFail) onFail(msg, xhr);
			}
		});
	}

	function quantities() {
		var qty = {};
		$("#ncLines input.ncQty").each(function () {
			var v = $(this).val();
			if (v !== "" && Number(v) > 0) qty[$(this).attr("idSale")] = v;
		});
		return qty;
	}

	function payload(extra) {
		var data = { idInvoice: currentInvoice };
		$.each(quantities(), function (idSale, v) { data["qty[" + idSale + "]"] = v; });
		return $.extend(data, extra || {});
	}

	function refreshPreview() {

		clearTimeout(previewTimer);
		previewTimer = setTimeout(function () {

			if ($.isEmptyObject(quantities())) {
				$("#ncSubtotal, #ncTax, #ncTotal").text(money(0));
				return;
			}

			post(payload({ action: "preview" }), function (r) {
				$("#ncSubtotal").text(money(r.data.totals.subtotal));
				$("#ncTax").text(money(r.data.totals.tax));
				$("#ncTotal").text(money(r.data.totals.total));
			}, function (msg) {
				$("#ncSubtotal, #ncTax, #ncTotal").text("—");
				fncToastr("error", msg);
			});

		}, 250);
	}

	function applyMode() {

		var total = $("#ncModeTotal").is(":checked");

		$("#ncLines input.ncQty").each(function () {
			var max = Number($(this).attr("max"));
			$(this).prop("disabled", total || max === 0).val(total ? (max > 0 ? max : "") : "");
		});

		refreshPreview();
	}

	$(document).on("click", ".creditNoteBtn", function () {

		currentInvoice = $(this).attr("idInvoice");
		ensureModal();

		post({ action: "lines", idInvoice: currentInvoice }, function (r) {

			lines = r.data.lines;
			$("#ncInvoiceNumber").text(r.data.invoice);
			$("#ncMotive").val("");
			$("#ncRefundMethod").val(r.data.refund_method || "efectivo");

			var html = "";
			$.each(lines, function (i, l) {
				html += '<tr><td><span class="badge bg-secondary me-1">' + esc(l.sku) + '</span>' + esc(l.title) + '</td>' +
					'<td class="text-end">' + esc(l.invoiced) + '</td><td class="text-end">' + esc(l.remaining) + '</td>' +
					'<td><input type="number" class="form-control form-control-sm ncQty" idSale="' + esc(l.id_sale) + '" min="0" max="' + esc(l.remaining) + '" step="1"></td></tr>';
			});
			$("#ncLines").html(html);
			$("#ncModeTotal").prop("checked", true);
			applyMode();
			$("#creditNoteModal").modal("show");

		}, function (msg) {
			fncSweetAlert("error", msg, "");
		});
	});

	$(document).on("change", "input[name=ncMode]", applyMode);

	$(document).on("input change", "#ncLines input.ncQty", function () {
		var max = Number($(this).attr("max"));
		if (Number($(this).val()) > max) $(this).val(max);
		refreshPreview();
	});

	$(document).on("click", "#ncConfirm", function () {

		var motive = $.trim($("#ncMotive").val());

		if (motive === "") {
			fncToastr("error", "El motivo es obligatorio");
			return;
		}

		if ($.isEmptyObject(quantities())) {
			fncToastr("error", "Seleccione al menos un producto a devolver");
			return;
		}

		fncSweetAlert("confirm", "¿Emitir la nota de crédito? Se enviará al SRI y no se puede deshacer.", "").then(function (resp) {

			if (!resp) return;

			fncSweetAlert("loading", "Firmando la nota de crédito...", "");

			post(payload({ action: "create", motive: motive, refundMethod: $("#ncRefundMethod").val() }), function (r) {
				fncSweetAlert("close", "", "");
				$("#creditNoteModal").modal("hide");
				fncSweetAlert("success", r.message, window.location.pathname);
			}, function (msg) {
				fncSweetAlert("close", "", "");
				fncSweetAlert("error", msg, "");
			});
		});
	});

	/*=============================================
	"Reenviar al SRI" of a credit note (list page)
	=============================================*/
	$(document).on("click", ".resendCreditNote", function () {

		var idCreditNote = $(this).attr("idCreditNote");

		fncSweetAlert("confirm", "¿Reenviar esta nota de crédito al SRI ahora?", "").then(function (resp) {

			if (!resp) return;

			fncSweetAlert("loading", "Enviando al SRI, puede tardar unos segundos...", "");

			post({ action: "resend", idCreditNote: idCreditNote }, function (r) {
				fncSweetAlert("close", "", "");
				fncSweetAlert(r.ok ? "success" : "error", r.message, window.location.pathname);
			}, function (msg) {
				fncSweetAlert("close", "", "");
				fncSweetAlert("error", msg, "");
			});
		});
	});

})();
