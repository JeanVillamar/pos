<?php 

require_once "connection.php";
require_once "get.model.php";

class DeleteModel{

	// Test seam: optional callable($sql) invoked right before execute()
	static public $beforeExecute = null;

	/*=============================================
	Peticion Delete para eliminar datos de forma dinámica
	=============================================*/

	static public function deleteData($table, $id, $nameId){

		/*=============================================
		Validar el ID
		=============================================*/

		$response = GetModel::getDataFilter($table, $nameId, $nameId, $id, null,null,null,null);
		
		// A failed lookup (false) is an error, not an absent row
		if($response === false){

			return false;

		}

		if(empty($response)){

			return null;

		}

		/*=============================================
		Eliminamos registros
		=============================================*/

		$sql = "DELETE FROM $table WHERE $nameId = :$nameId";

		$link = Connection::connect();

		try{

			$stmt = $link->prepare($sql);

			$stmt->bindParam(":".$nameId, $id, PDO::PARAM_STR);

			if(self::$beforeExecute !== null){

				call_user_func(self::$beforeExecute, $sql);

			}

			$ok = $stmt -> execute();

		}catch(PDOException $Exception){

			// The detail goes to the log only, never to the response
			error_log("DeleteModel delete failed: ".$Exception->getMessage());

			return false;

		}

		if($ok){

			$response = array(

				"comment" => "The process was successful"
			);

			return $response;
		
		}else{

			return $link->errorInfo();

		}

	}

}