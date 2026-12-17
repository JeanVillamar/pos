<!--==============================
Summary of sales and profit. The page does not wait for the numbers:
reports.js asks for them (ajax/report.ajax.php)
 ================================-->

<link rel="stylesheet" href="/views/assets/css/reports/reports.css">

<div class="col-12 mb-3 position-relative report" id="report">

	<?php if ($_SESSION["admin"]->rol_admin == "superadmin"): ?>

		<div class="position-absolute" style="top:4px; right:12px; z-index:1">

			<button type="button" class="btn btn-sm text-muted m-0 px-1 py-0 border-0 deleteModule" idModule=<?php echo base64_encode($module->id_module) ?> aria-label="Quitar el resumen">
				<i class="bi bi-trash"></i>
			</button>

		</div>

	<?php endif ?>

	<form class="report-filters" id="reportFilters">

		<select class="form-select form-select-sm rounded" name="period" aria-label="Periodo">
			<option value="hoy">Hoy</option>
			<option value="7d">Últimos 7 días</option>
			<option value="30d" selected>Últimos 30 días</option>
			<option value="mes">Este mes</option>
			<option value="mes_anterior">Mes anterior</option>
			<option value="anio">Este año</option>
			<option value="rango">Elegir fechas</option>
		</select>

		<span class="report-range" hidden>
			<input type="date" class="form-control form-control-sm rounded" name="from" aria-label="Desde">
			<input type="date" class="form-control form-control-sm rounded" name="to" aria-label="Hasta">
		</span>

		<span class="report-note" id="reportDates" aria-live="polite">Calculando…</span>

	</form>

	<div id="reportBody"></div>

</div>

<script src="/views/assets/js/reports/reports.js"></script>
