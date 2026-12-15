<?php if ($module->columns[$i]->type_column == "chatgpt"): ?>

	<div class="input-group mb-3">

		<span class="input-group-text rounded-start">Prompt: </span>

		<textarea 
		class="form-control rounded-end changeChatGPT"
		idPrompt="<?php echo pos_html($module->columns[$i]->id_column) ?>"
		titlePrompt="<?php echo pos_html($module->columns[$i]->title_column) ?>"
		><?php echo pos_html($module->columns[$i]->matrix_column) ?></textarea>

	</div>

	<textarea 
	class="form-control rounded summernote"
	id="<?php echo pos_html($module->columns[$i]->title_column) ?>" 
	name="<?php echo pos_html($module->columns[$i]->title_column) ?>"><?php if (!empty($data)): ?><?php echo pos_html(urldecode($data[$module->columns[$i]->title_column])) ?><?php endif ?></textarea>

<?php endif ?>