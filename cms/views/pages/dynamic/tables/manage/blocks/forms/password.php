<?php if ($module->columns[$i]->type_column == "password"): ?>

 	<input 
	type="password" 
	class="form-control rounded"
	id="<?php echo pos_html($module->columns[$i]->title_column) ?>"
	name="<?php echo pos_html($module->columns[$i]->title_column) ?>"
	placeholder="******"
	>
 	
<?php endif ?>
