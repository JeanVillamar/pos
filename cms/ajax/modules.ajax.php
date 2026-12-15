<?php 

require_once "../controllers/ajaxguard.controller.php";

/*=============================================
Only a logged-in admin may use this endpoint
=============================================*/

AjaxGuard::enforce(AjaxGuard::BUILDER);

require_once "../controllers/curl.controller.php";
require_once "../controllers/install.controller.php";

class ModulesAjax{

	/*=============================================
	Eliminar Módulo
	=============================================*/ 

	public $idModuleDelete;
	public $token; 

	public function deleteModule(){

		/*=============================================
		Validar columnas vinculadas al módulo
		=============================================*/

		$url = "columns?linkTo=id_module_column&equalTo=".ApiUrl::int(base64_decode($this->idModuleDelete));
		$method = "GET";
		$fields = array();

		$getColumn = CurlController::request($url,$method,$fields);

		if($getColumn->status == 200){

			echo "error";
		
		}else{

			/*=============================================
			Traer la info del módulo para saber si es tabla
			=============================================*/

			$url = "modules?linkTo=id_module&equalTo=".ApiUrl::int(base64_decode($this->idModuleDelete))."&select=type_module,title_module";
			$method = "GET";
			$fields = array();

			$module = CurlController::request($url,$method,$fields);

			if($module->status == 200){

				if($module->results[0]->type_module == "tables"){

					/*=============================================
					Eliminar la tabla de la BD en MySQL
					=============================================*/

					$sqlDestroyTable = "DROP TABLE ".$module->results[0]->title_module;

					$stmtDestroyTable = InstallController::connect()->prepare($sqlDestroyTable);

					$stmtDestroyTable->execute();
				}
			}

			/*=============================================
			Eliminar el módulo
			=============================================*/

			$url = "modules?id=".ApiUrl::int(base64_decode($this->idModuleDelete))."&nameId=id_module&token=".$this->token."&table=admins&suffix=admin";
			$method = "DELETE";
			$fields = array();

			$deleteModule = CurlController::request($url,$method,$fields);

			if($deleteModule->status == 200){

				echo $deleteModule->status;
			}

		}

	}

}

if(isset($_POST["idModuleDelete"])){

	$ajax = new ModulesAjax();
	$ajax -> idModuleDelete = $_POST["idModuleDelete"];
	$ajax -> token = AjaxGuard::token();
	$ajax -> deleteModule();
}