<?php if ($module->columns[$i]->type_column == "relations"): ?>

	<?php

	/*=============================================
	Traemos todas las tablas
	=============================================*/

	require_once "controllers/install.controller.php";
	$tables = InstallController::getTables();

	?>

	<select
		class="form-select rounded mb-3 select2 changeRelations"
		idColumn="<?php echo pos_html($module->columns[$i]->id_column) ?>">

		<?php if ($module->columns[$i]->matrix_column != null): ?>

			<option value="<?php echo pos_html($module->columns[$i]->matrix_column) ?>"><?php echo pos_html($module->columns[$i]->matrix_column) ?></option>

		<?php else: ?>

			<option value="">Seleccione Tabla</option>


		<?php endif	?>

		<?php foreach ($tables as $index => $item): ?>

			<option value="<?php echo pos_html($item) ?>" <?php if (!empty($data) && $module->columns[$i]->matrix_column == $item): ?> selected <?php endif ?>><?php echo pos_html($item) ?></option>

		<?php endforeach ?>


	</select>

	<div class="mb-3"></div>

	<select
		class="form-select rounded select2 selectRelations"
		data-options="column=<?php echo (int)$module->columns[$i]->id_column ?>"
		name="<?php echo pos_html($module->columns[$i]->title_column) ?>"
		id="<?php echo pos_html($module->columns[$i]->title_column) ?>">

		<?php if ($module->columns[$i]->matrix_column != null): ?>

			<?php

			// Only the first rows and the saved one: the rest are searched while typing
			require_once "controllers/selectoptions.controller.php";
			$selectedRow = !empty($data) ? $data[$module->columns[$i]->title_column] : null;

			?>

			<?php foreach (SelectOptions::relation($module->columns[$i], $_SESSION["admin"], "", $selectedRow) as $idRow => $label): ?>

				<option value="<?php echo pos_html($idRow) ?>" <?php if ($selectedRow !== null && $idRow == $selectedRow): ?> selected <?php endif ?>><?php echo pos_html($label) ?></option>

			<?php endforeach ?>

		<?php endif ?>


	</select>

<?php endif ?>