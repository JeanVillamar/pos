<?php 

require_once __DIR__ . "/../../../../../../controllers/selectoptions.controller.php";

// Only the client of the order and the first ones: the rest are searched while typing
$selectedClient = !empty($order) ? (int)$order->id_client_order : 0;
$clients = SelectOptions::clients();

if($selectedClient > 0 && !isset($clients[$selectedClient])){

	$clients += SelectOptions::client($selectedClient);
}

 ?>


<div class="row mb-4">
	
	<div class="col-7">
		
		<div class="form-group">
			
			<label class="mb-1" for="clientList">Cliente</label>
			<span class="btn badge badge-default border-0 float-end rounded bg-purple <?php if (empty($order)): ?>
 			d-none <?php endif ?>" id="addClient">Agregar</span>

			<select class="form-control rounded-start custom-select select2" id="clientList" data-options="clients=1">
				
				<option value="">Buscar</option>

				<?php foreach ($clients as $id => $label): ?>

					<option value="<?php echo (int)$id ?>" <?php if ($id == $selectedClient): ?> selected <?php endif ?>><?php echo pos_html($label) ?></option>

				<?php endforeach ?>

			</select>

		</div>

	</div>

	<div class="col-5">
		
		<div class="form-group">
			
			<label class="mb-1" for="seller">Vendedor</label>

			<div class="input-group">
				
				<input type="text" readonly class="form-control rounded-start bg-light" 
				id="seller"
				idAdmin="<?php echo $_SESSION["admin"]->id_admin ?>" 
				value="<?php echo pos_html(urldecode($_SESSION["admin"]->name_admin)) ?>">
				<span class="input-group-text rounded-end bg-light"><i class="fas fa-user-tie"></i></span>
			</div>

		</div>	

	</div>	



</div>