<?php

/*=============================================
Correo: SMTP account that each office uses to email its invoices and credit
notes (superadmin/admin; an admin bound to an office only sees that one).
Saved through ajax/mailsettings.ajax.php. The password is never printed.
=============================================*/

require_once "controllers/mailsettings.controller.php";
require_once "controllers/escape.helper.php";

if (AjaxGuard::decide($_SESSION["admin"] ?? null, AjaxGuard::BUILDER) != 200) {

	include "pages/404/404.php";
	return;
}

$offices = CurlController::request("offices?select=id_office,title_office&orderBy=id_office&orderMode=ASC", "GET", array());
$offices = ($offices && $offices->status == 200) ? $offices->results : array();
$offices = array_filter($offices, fn ($office) => MailSettings::canManage($_SESSION["admin"], $office->id_office));

?>

<div class="container-fluid py-3 p-lg-4">

	<div class="d-lg-flex justify-content-lg-between mt-2 mb-3">

		<div class="h5 ps-2">Correo</div>

		<ul class="nav justify-content-lg-end">
			<li class="nav-item"><a class="nav-link py-0 px-0 text-dark" href="/">Inicio</a></li>
			<li class="nav-item ps-3">/</li>
			<li class="nav-item"><a class="nav-link py-0 disabled" href="#">Correo</a></li>
		</ul>

	</div>

	<p class="text-muted small ps-2">
		Cuenta desde la que cada sucursal envía sus facturas y notas de crédito. Si una sucursal no tiene cuenta propia, se usa la general del sistema.
	</p>

	<div class="row">

		<?php if (empty($offices)): ?>
			<div class="col-12 text-muted">No hay sucursales que puedas configurar.</div>
		<?php endif ?>

		<?php foreach ($offices as $office): ?>

			<?php

			$id = (int)$office->id_office;
			$setting = null;
			$failed = false;

			try {
				$setting = MailSettings::stored($id);
			} catch (RuntimeException $e) {
				$failed = true;
			}

			$gmail = !$setting || $setting->provider_mail_setting === "gmail";
			$lastError = $setting->last_error_mail_setting ?? "";

			?>

			<div class="col-12 col-xl-6 mb-4">
				<div class="card rounded h-100">
					<div class="card-body">

						<div class="d-flex justify-content-between mb-3">
							<h6 class="mb-0"><?php echo pos_html(urldecode((string)$office->title_office)) ?></h6>
							<span class="badge <?php echo $setting ? "bg-success" : "bg-secondary" ?>"><?php echo $setting ? "Cuenta propia" : "Cuenta general" ?></span>
						</div>

						<?php if ($failed): ?>

							<div class="alert alert-danger mb-0">No se pudo leer la configuración de esta sucursal. Recarga la página.</div>

						<?php else: ?>

						<?php if ($lastError !== ""): ?>
							<div class="alert alert-warning small">Último envío fallido: <?php echo pos_html($lastError) ?></div>
						<?php endif ?>

						<form method="POST" class="mailSettingsForm" idOffice="<?php echo $id ?>">

							<?php echo CsrfController::field() ?>

							<div class="mb-3">
								<label class="form-label" for="provider<?php echo $id ?>">Proveedor</label>
								<select class="form-select rounded mailProvider" id="provider<?php echo $id ?>" name="provider">
									<option value="gmail" <?php echo $gmail ? "selected" : "" ?>>Gmail</option>
									<option value="other" <?php echo $gmail ? "" : "selected" ?>>Otro (SMTP de tu hosting)</option>
								</select>
							</div>

							<div class="mailOther <?php echo $gmail ? "d-none" : "" ?>">

								<div class="row">
									<div class="col-8 mb-3">
										<label class="form-label" for="host<?php echo $id ?>">Servidor SMTP</label>
										<input type="text" class="form-control rounded" id="host<?php echo $id ?>" name="host" maxlength="253" placeholder="mail.tunegocio.com" value="<?php echo $gmail ? "" : pos_html($setting->host_mail_setting) ?>">
									</div>
									<div class="col-4 mb-3">
										<label class="form-label" for="port<?php echo $id ?>">Puerto</label>
										<select class="form-select rounded" id="port<?php echo $id ?>" name="port">
											<?php foreach (MailSettings::PORTS as $port => $secure): ?>
												<option value="<?php echo $port ?>" <?php echo (int)($setting->port_mail_setting ?? 587) === $port ? "selected" : "" ?>><?php echo $port." (".strtoupper($secure).")" ?></option>
											<?php endforeach ?>
										</select>
									</div>
								</div>

								<div class="mb-3">
									<label class="form-label" for="from<?php echo $id ?>">Correo que envía</label>
									<input type="email" class="form-control rounded" id="from<?php echo $id ?>" name="from" maxlength="254" placeholder="facturas@tunegocio.com" value="<?php echo $gmail ? "" : pos_html($setting->from_mail_setting) ?>">
								</div>

							</div>

							<div class="mb-3">
								<label class="form-label" for="user<?php echo $id ?>"><span class="mailGmail <?php echo $gmail ? "" : "d-none" ?>">Correo de Gmail</span><span class="mailOther <?php echo $gmail ? "d-none" : "" ?>">Usuario (casi siempre el mismo correo)</span></label>
								<input type="text" class="form-control rounded" id="user<?php echo $id ?>" name="user" maxlength="254" autocomplete="off" value="<?php echo $setting ? pos_html($setting->user_mail_setting) : "" ?>">
							</div>

							<div class="mb-3">
								<label class="form-label" for="password<?php echo $id ?>">Contraseña</label>
								<input type="password" class="form-control rounded" id="password<?php echo $id ?>" name="password" maxlength="500" autocomplete="new-password" placeholder="<?php echo $setting ? "Déjala vacía para conservar la actual" : "" ?>">
								<div class="form-text mailGmail <?php echo $gmail ? "" : "d-none" ?>">
									Usa una <strong>contraseña de aplicación</strong>, no la normal: activa la verificación en dos pasos de tu cuenta de Google y créala en
									<strong>myaccount.google.com/apppasswords</strong>.
								</div>
							</div>

							<button type="submit" class="btn btn-default backColor rounded">Guardar</button>

							<?php if ($setting): ?>
								<button type="button" class="btn btn-light border rounded mailRemove">Usar la cuenta general</button>
							<?php endif ?>

						</form>

						<?php if ($setting): ?>

							<hr>

							<label class="form-label" for="to<?php echo $id ?>">Enviar un correo de prueba a</label>
							<div class="input-group mailTest" idOffice="<?php echo $id ?>">
								<input type="email" class="form-control" id="to<?php echo $id ?>" maxlength="254" value="<?php echo pos_html($_SESSION["admin"]->email_admin ?? "") ?>">
								<button type="button" class="btn btn-dark mailTestSend">Enviar prueba</button>
							</div>
							<div class="form-text">Se usa la cuenta ya guardada.</div>

						<?php endif ?>

						<?php endif ?>

					</div>
				</div>
			</div>

		<?php endforeach ?>

	</div>

</div>
