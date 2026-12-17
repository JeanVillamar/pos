<?php

require_once __DIR__ . '/ajaxguard.controller.php';
require_once __DIR__ . '/secret.controller.php';
require_once __DIR__ . '/password.helper.php';
require_once __DIR__ . '/secretcolumns.helper.php';

class DynamicController{

	/*=============================================
	Gestión de datos dinámicos
	=============================================*/	

	public function manage(){

		if(isset($_POST["module"])){

			// The module comes from the browser
			if(AjaxGuard::isDedicated(json_decode($_POST["module"])->title_module ?? null)){

				return;
			}

			echo '<script>

				fncMatPreloader("on");
			    fncSweetAlert("loading", "Procesando...", "");

			</script>';

			$module = json_decode($_POST["module"]);

			// Copying or adding a document here would let the browser choose its office
			if(!isset($_POST["idItem"]) && AjaxGuard::isIssued($module->title_module ?? null)){

				echo '<script>

					fncMatPreloader("off");
					fncFormatInputs();
					fncSweetAlert("error","Los comprobantes solo se crean al facturar una orden o emitir una nota de crédito","");

				</script>';

				return;
			}

			// Secret columns (session token, recovery code...) are never read or written here
			$module->columns = SecretColumns::formColumns($module->columns);

			foreach ($module->columns as $column) {

				if($column->type_column == "password" && !pos_password_is_hashable($_POST[$column->title_column] ?? "")){

					echo pos_password_rejected_script();
					return;
				}
			}

			/*=============================================
			Editar datos
			=============================================*/

			if(isset($_POST["idItem"])){

				/*=============================================
				Actualizar datos
				=============================================*/

				$url = ApiUrl::name($module->title_module)."?id=".ApiUrl::int(base64_decode($_POST["idItem"]))."&nameId=id_".ApiUrl::name($module->suffix_module)."&token=".$_SESSION["admin"]->token_admin."&table=admins&suffix=admin";
				$method = "PUT";
				$fields = "";
				$count = 0;

				foreach ($module->columns as $key => $value) {

					if($value->title_column == "password_certification_information" && empty($_POST[$value->title_column])){

						// Mantener la clave del certificado existente cuando el campo queda vacío al editar.

					}else if($value->title_column == "password_certification_information"){

						$fields.= $value->title_column."=".urlencode(SecretController::encrypt(trim($_POST[$value->title_column])))."&";

					}else if($value->type_column == "password" && empty($_POST[$value->title_column])){

						// Mantener la contraseña existente cuando el campo queda vacío al editar.

					}else if($value->type_column == "password" && !empty($_POST[$value->title_column])){

						$fields.= $value->title_column."=".urlencode(password_hash(trim($_POST[$value->title_column]), PASSWORD_DEFAULT))."&";

					}else if($value->type_column == "email"){

						$fields.= $value->title_column."=".trim($_POST[$value->title_column])."&";

					}else{
					
						$fields.= $value->title_column."=".urlencode(trim($_POST[$value->title_column]))."&";

					}
					
					$count++;

					if($count == count($module->columns)){

						$fields = substr($fields,0,-1);

						$update = CurlController::request($url,$method,$fields);

						if($update->status == 200){

							echo '

								<script>

									fncMatPreloader("off");
									fncFormatInputs();
								    fncSweetAlert("success","El registro ha sido actualizado con éxito", setTimeout(()=>window.location="/'.$module->url_page.'",1000));
									

								</script>

							';

							
					
						}
					}
				
				}


			}else{
		
				/*=============================================
				Crear datos
				=============================================*/

				$url = ApiUrl::name($module->title_module)."?token=".$_SESSION["admin"]->token_admin."&table=admins&suffix=admin";

				$method = "POST";
				$fields = array();
				$count = 0;

				foreach ($module->columns as $key => $value) {

					$valueInput = trim($_POST[$value->title_column] ?? '');

					if($value->title_column == "password_certification_information"){

						$fields[$value->title_column] = SecretController::encrypt($valueInput);

					}else switch ($value->type_column) {

						case 'password':
							$fields[$value->title_column] = password_hash($valueInput, PASSWORD_DEFAULT);
							break;

						case 'email':
						case 'text':
							$fields[$value->title_column] = $valueInput;
							break;

						case 'datetime':
							$fields[$value->title_column] = ($valueInput === '')
								? '1900-01-01 00:00:00'
								: urldecode($valueInput);
							break;

						case 'double':
						case 'money':
							$fields[$value->title_column] = ($valueInput === '') ? 0 : floatval($valueInput);
							break;

						default:
							$fields[$value->title_column] = $valueInput;
					}
					
					$count++;

					if($count == count($module->columns)){

						$fields["date_created_".$module->suffix_module] = date("Y-m-d");

						$save = CurlController::request($url,$method,$fields);

						if($save->status == 200){

							echo '

								<script>

									fncMatPreloader("off");
									fncFormatInputs();
								    fncSweetAlert("success","El registro ha sido guardado con éxito", setTimeout(()=>window.location="/'.$module->url_page.'",1000));
									

								</script>

							';
							
						}
					}
				
				}

			}

		}

	}

}
