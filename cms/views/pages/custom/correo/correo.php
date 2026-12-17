<?php

/*=============================================
Correo: SMTP accounts that email the invoices and credit notes of the business
(superadmin and general admins). The main one serves every office; extra ones,
only the offices assigned to them. Saved through ajax/mailsettings.ajax.php.
The passwords are never printed.
=============================================*/

require_once "controllers/mailsettings.controller.php";
require_once "controllers/escape.helper.php";

if (!MailSettings::canManage($_SESSION["admin"] ?? null)) {

	include "pages/404/404.php";
	return;
}

$offices = CurlController::request("offices?select=id_office,title_office&orderBy=id_office&orderMode=ASC", "GET", array());
$offices = ($offices && $offices->status == 200) ? $offices->results : array();

$failed = false;
$accounts = array();

try {
	$accounts = MailSettings::accounts();
} catch (RuntimeException $e) {
	$failed = true;
}

$hasMain = !empty($accounts[0]->main_mail_setting);
$taken = array_merge(array(), ...array_map(array("MailSettings", "officesOf"), $accounts));

// Cards: the main account (even if empty), the extra ones and a blank extra one
$cards = $hasMain ? $accounts : array_merge(array(null), $accounts);

if ($hasMain && count($offices) > 1 && count($taken) < count($offices)) {
	$cards[] = null;
}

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
		Cuenta desde la que se envían las facturas y notas de crédito. Basta con la principal: la usan todas las sucursales y el mensaje indica de cuál viene.
	</p>

	<div class="row">

		<?php if ($failed): ?>
			<div class="col-12"><div class="alert alert-danger">No se pudo leer la configuración de correo. Recarga la página.</div></div>
		<?php $cards = array(); endif ?>

		<?php foreach ($cards as $position => $setting): ?>

			<?php

			$id = (int)($setting->id_mail_setting ?? 0);
			$isMain = $position === 0;
			$isNew = !$isMain && !$setting;
			$gmail = !$setting || $setting->provider_mail_setting === "gmail";
			$lastError = $setting->last_error_mail_setting ?? "";
			$own = $setting ? MailSettings::officesOf($setting) : array();

			?>

			<?php if ($isNew): ?>
				<div class="col-12 mb-3">
					<button type="button" class="btn btn-light border rounded" data-bs-toggle="collapse" data-bs-target="#mailNew">Agregar cuenta para otro negocio</button>
				</div>
			<?php endif ?>

			<div class="col-12 col-xl-6 mb-4 <?php echo $isNew ? "collapse" : "" ?>" <?php echo $isNew ? 'id="mailNew"' : "" ?>>
				<div class="card rounded h-100">
					<div class="card-body">

						<div class="d-flex justify-content-between mb-3">
							<h6 class="mb-0"><?php echo $isMain ? "Cuenta principal" : ($isNew ? "Nueva cuenta adicional" : "Cuenta adicional") ?></h6>
							<span class="badge <?php echo $setting ? "bg-success" : "bg-secondary" ?>"><?php echo $setting ? "Configurada" : "Sin configurar" ?></span>
						</div>

						<?php if ($isMain && !$setting): ?>
							<p class="small text-muted">Mientras no la configures, se usa la cuenta del sistema.</p>
						<?php endif ?>

						<div class="alert alert-warning small mailWarning <?php echo $lastError === "" ? "d-none" : "" ?>">Último envío fallido: <span><?php echo pos_html($lastError) ?></span></div>

						<form method="POST" class="mailSettingsForm" account="<?php echo $id ?>">

							<?php echo CsrfController::field() ?>
							<input type="hidden" name="kind" value="<?php echo $isMain ? "main" : "extra" ?>">

							<?php if (!$isMain): ?>
								<fieldset class="mb-3">
									<legend class="form-label fs-6">Sucursales que la usan</legend>
									<?php foreach ($offices as $office): ?>
										<?php

										$idOffice = (int)$office->id_office;
										$mine = in_array($idOffice, $own, true);

										// Already assigned to another extra account
										if (!$mine && in_array($idOffice, $taken, true)) {
											continue;
										}

										?>
										<div class="form-check">
											<input type="checkbox" class="form-check-input" id="office<?php echo $id."_".$idOffice ?>" name="offices[]" value="<?php echo $idOffice ?>" <?php echo $mine ? "checked" : "" ?>>
											<label class="form-check-label" for="office<?php echo $id."_".$idOffice ?>"><?php echo pos_html(urldecode((string)$office->title_office)) ?></label>
										</div>
									<?php endforeach ?>
								</fieldset>
							<?php endif ?>

							<div class="mb-3">
								<label class="form-label" for="provider<?php echo $id ?>">Proveedor</label>
								<select class="form-select rounded mailProvider" id="provider<?php echo $id ?>" name="provider">
									<option value="gmail" <?php echo $gmail ? "selected" : "" ?>>Gmail</option>
									<option value="other" <?php echo $gmail ? "" : "selected" ?>>Otro (SMTP de tu hosting)</option>
								</select>
							</div>

							<fieldset class="mailOther <?php echo $gmail ? "d-none" : "" ?>" <?php echo $gmail ? "disabled" : "" ?>>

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

							</fieldset>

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
								<button type="button" class="btn btn-light border rounded mailRemove">Quitar cuenta</button>
							<?php endif ?>

						</form>

						<?php if ($setting): ?>

							<hr>

							<label class="form-label" for="to<?php echo $id ?>">Enviar un correo de prueba a</label>
							<div class="input-group mailTest" account="<?php echo $id ?>">
								<input type="email" class="form-control" id="to<?php echo $id ?>" maxlength="254" value="<?php echo pos_html($_SESSION["admin"]->email_admin ?? "") ?>">
								<button type="button" class="btn btn-dark mailTestSend">Enviar prueba</button>
							</div>
							<div class="form-text">Se usa la cuenta ya guardada.</div>

						<?php endif ?>

					</div>
				</div>
			</div>

		<?php endforeach ?>

	</div>

</div>
