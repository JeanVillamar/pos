<?php

require_once "../controllers/ajaxguard.controller.php";

/*=============================================
Only a logged-in admin may use this endpoint
=============================================*/

AjaxGuard::enforce(AjaxGuard::BUILDER);

require_once "../controllers/curl.controller.php";
require_once "../controllers/escape.helper.php";
require_once "../controllers/secretcolumns.helper.php";

class DynamicFormsController{

	public $matrix_column;
	public $id_column;
	public $pre_value;
	public $token;

	public function updateMatrixColumn(){

		$url = "columns?id=".ApiUrl::int($this->id_column)."&nameId=id_column&token=".$this->token."&table=admins&suffix=admin";
		$method = "PUT";
		$fields = "matrix_column=".$this->matrix_column;

		$updateMatrix = CurlController::request($url,$method,$fields);

		if($updateMatrix->status == 200){

			$url = "columns?linkTo=id_column&equalTo=".ApiUrl::int($this->id_column)."&select=matrix_column";
			$method = "GET";
			$fields = array();

			$getMatrix = CurlController::request($url,$method,$fields);

			if($getMatrix->status == 200){

				$html = "";
				$count = 0;

				foreach (explode(",",$getMatrix->results[0]->matrix_column) as $key => $value) {

					$selected = "";

					if($this->pre_value != null){

						if($value == $this->pre_value){

							$selected = "selected";
						}
					}
					
					$html .= '<option value="'.pos_html($value).'" '.$selected.'>'.pos_html($value).'</option>';
					
					$count++;

					if($count == count(explode(",",$getMatrix->results[0]->matrix_column))){

						echo $html;
					}

				}

			}

		}

	}

	/*=============================================
	Devolver información de la tabla
	=============================================*/

	public $table;

	public function getTable(){

		$url = "columns?id=".ApiUrl::int($this->id_column)."&nameId=id_column&token=".$this->token."&table=admins&suffix=admin";
		$method = "PUT";
		$fields = "matrix_column=".$this->table;

		$updateMatrix = CurlController::request($url,$method,$fields);

		if($updateMatrix->status == 200){

			$url = ApiUrl::name($this->table);
			$method = "GET";
			$fields = array();

			$columns = CurlController::request($url,$method,$fields);

			if($columns->status == 200){

				echo urldecode(json_encode($columns->results));
			
			}

		}
	}


	/*=============================================
	Actualizar matrix y Devolver consulta chatgpt
	=============================================*/

	public $matrix_prompt;
	public $id_prompt;

	public function updateMatrixPrompt(){

		$url = "columns?id=".ApiUrl::int($this->id_prompt)."&nameId=id_column&token=".$this->token."&table=admins&suffix=admin";
		$method = "PUT";
		$fields = "matrix_column=".$this->matrix_prompt;

		$updateMatrix = CurlController::request($url,$method,$fields);

		if($updateMatrix->status == 200 && !empty($this->matrix_prompt)){

			/*=============================================
			Traer info del administrador
			=============================================*/

			// The generic GET never returns secrets: the ChatGPT key has its own narrow route
			$url = "admins?secret=chatgpt&token=".rawurlencode($this->token);
			$method = "GET";
			$fields = array();

			$admin = CurlController::request($url,$method,$fields);

			$key = SecretColumns::chatgptKey($admin, $_SESSION["admin"]->id_admin ?? 0);

			// Without a key the answer is empty: the form keeps its text and warns
			if($key !== null){

				$chatGPT = CurlController::chatGPT($this->matrix_prompt,$key->token,$key->org ?? "");
				
				echo $chatGPT;
			}

		}


	}
}

/*=============================================
Variables POST
=============================================*/ 

if(isset($_POST["matrix_column"])){

	$ajax = new DynamicFormsController();
	$ajax -> matrix_column = $_POST["matrix_column"];
	$ajax -> id_column = $_POST["id_column"];
	$ajax -> pre_value = $_POST["pre_value"];
	$ajax -> token = AjaxGuard::token();
	$ajax -> updateMatrixColumn(); 

}

if(isset($_POST["table"])){

	AjaxGuard::enforceTable($_POST["table"]);

	$ajax = new DynamicFormsController();
	$ajax -> table = $_POST["table"];
	$ajax -> id_column = $_POST["id_column"];
	$ajax -> token = AjaxGuard::token();
	$ajax -> getTable(); 

}

if(isset($_POST["matrix_prompt"])){

	$ajax = new DynamicFormsController();
	$ajax -> matrix_prompt = $_POST["matrix_prompt"];
	$ajax -> id_prompt = $_POST["id_prompt"];
	$ajax -> token = AjaxGuard::token();
	$ajax -> updateMatrixPrompt(); 

}
