<?php if ($module->columns[$i]->type_column == "code"): ?>

	<textarea 
	class="form-control rounded summernote"
	id="<?php echo pos_html($module->columns[$i]->title_column) ?>" 
	name="<?php echo pos_html($module->columns[$i]->title_column) ?>"><?php if (!empty($data)): ?><?php echo pos_html(urldecode($data[$module->columns[$i]->title_column])) ?><?php endif ?></textarea>

<?php endif ?>