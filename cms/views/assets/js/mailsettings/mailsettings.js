/*=============================================
Correo page: SMTP accounts of the business. Everything is validated by
ajax/mailsettings.ajax.php; the CSRF header is added by $.ajaxSetup.
=============================================*/

(function () {

	function send(button, data, done) {

		button.prop("disabled", true);
		fncMatPreloader("on");

		$.ajax({
			url: "/ajax/mailsettings.ajax.php",
			method: "POST",
			data: data,
			dataType: "json"
		}).done(function (response) {
			fncToastr("success", response.message);
			if (done) done();
		}).fail(function (xhr) {
			var answer = xhr.responseJSON || {};
			fncToastr("error", answer.message || answer.error || "No se pudo completar la operación");
		}).always(function () {
			button.prop("disabled", false);
			fncMatPreloader("off");
		});
	}

	function reload() {
		setTimeout(function () { location.reload(); }, 1250);
	}

	$(document).on("change", ".mailProvider", function () {
		var form = $(this).closest("form");
		var gmail = $(this).val() === "gmail";
		form.find(".mailGmail").toggleClass("d-none", !gmail);
		form.find(".mailOther").toggleClass("d-none", gmail);
	});

	$(document).on("submit", ".mailSettingsForm", function (event) {
		event.preventDefault();
		var form = $(this);
		var data = form.serializeArray();
		data.push({ name: "action", value: "save" }, { name: "account", value: form.attr("account") });
		send(form.find("[type=submit]"), data, reload);
	});

	$(document).on("click", ".mailRemove", function () {
		send($(this), { action: "remove", account: $(this).closest("form").attr("account") }, reload);
	});

	$(document).on("click", ".mailTestSend", function () {
		var box = $(this).closest(".mailTest");
		send($(this), { action: "test", account: box.attr("account"), to: box.find("input").val() });
	});

})();
