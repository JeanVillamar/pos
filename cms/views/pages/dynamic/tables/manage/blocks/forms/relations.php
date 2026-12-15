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
		name="<?php echo pos_html($module->columns[$i]->title_column) ?>"
		id="<?php echo pos_html($module->columns[$i]->title_column) ?>">

		<?php if ($module->columns[$i]->matrix_column != null): ?>

			<?php



			// echo '<script>console.log(' . json_encode($module->columns[$i]) . ');</script>';

			//filramos las relaciones que se hagan con la tabla admin y sucursales
			//pero antes se debe filtrar si es el superadmin, el admin o un vendedor que solo deben tener
			//acceso a su sucursal asignada
			if ($_SESSION['admin']->rol_admin == 'superadmin' || ($_SESSION['admin']->rol_admin == 'admin' && !isset($_SESSION['admin']->phone_office))) {
				$url = $module->columns[$i]->matrix_column; //como es el superadmin y un admin general se obtendra la data de todas las sucursales y usuarios



			} else {
				$idAdmin = $_SESSION['admin']->id_admin;
				//si es un usuario de una sucursal se obtendra la data de la sucursal a la que pertenece
				$idOffice = $_SESSION['admin']->id_office_admin;
				$nombre_tabla = $module->columns[$i]->matrix_column;
				$sufijo = explode("_", $module->columns[$i]->title_column)[1];
				//{{endpoint}}admins?select=*&linkTo=id_admin&equalTo=3
				if($nombre_tabla != 'offices'){
					$url = $nombre_tabla
						. '?select=*&linkTo=id_office_' . $sufijo
						. '&equalTo=' . $idOffice;
				}else{
					$url = $nombre_tabla
					. '?select=*&linkTo=id_' . substr($nombre_tabla, 0, -1)
					. '&equalTo=' . $idOffice;

				}
				
				// echo '<script>console.log(' . json_encode($url) . ');</script>';
			}

			// echo '<script>console.log(' . json_encode($url) . ');</script>';
			$method = "GET";
			$fields = array();

			$columnsTable = CurlController::request($url, $method, $fields);

			if ($columnsTable->status == 200) {

				$columnsTable = $columnsTable->results;

				// echo '<script>console.log(' . json_encode($columnsTable) . ');</script>';
			} else {

				$columnsTable = array();
			}

			?>

			<?php if (!empty($columnsTable)): ?>


				<!-- Recorremos los resultados para mostrarlos como opciones en el select -->
				<?php foreach ($columnsTable as $index => $item): ?>

					<?php
					// Convertimos el item en un array para acceder fácilmente a sus claves y valores
					$itemArray = json_decode(json_encode($item), true);
					$firstKey = array_keys($itemArray)[0];
					$secondKey = array_keys($itemArray)[1];
					?>

					<option value="<?php echo pos_html($itemArray[$firstKey]) ?>"
						<?php if (!empty($data) && $itemArray[$firstKey] == $data[$module->columns[$i]->title_column]): ?> selected <?php endif ?>>
						<?php echo pos_html($itemArray[$firstKey]) ?> - <?php echo pos_html(urldecode($itemArray[$secondKey])) ?>
					</option>

				<?php endforeach ?>

			<?php endif ?>

		<?php endif ?>


	</select>

<?php endif ?>