<?php 

require_once "models/delete.model.php";

class DeleteController{

	/*=============================================
	Peticion Delete para eliminar datos
	=============================================*/

	static public function deleteData($table, $id, $nameId){

		$response = DeleteModel::deleteData($table, $id, $nameId);
		
		$return = new DeleteController();
		$return -> fncResponse($response);

	}

	/*=============================================
	Respuestas del controlador
	=============================================*/

	static public function statusFor($response){

		if($response === false){ return 500; }

		return !empty($response) ? 200 : 404;

	}

	public function fncResponse($response){

		if($response === false){

			$json = array(

				'status' => 500,
				'results' => 'Internal Server Error',
				'method' => 'delete'

			);

		}else if(!empty($response)){

			$json = array(

				'status' => 200,
				'results' => $response

			);

		}else{

			$json = array(

				'status' => 404,
				'results' => 'Not Found',
				'method' => 'delete'

			);

		}

		echo json_encode($json, http_response_code($json["status"]));

	}

}