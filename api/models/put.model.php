<?php 

require_once "connection.php";
require_once "get.model.php";

class PutModel{

	/*=============================================
	Peticion Put para editar datos de forma dinámica
	=============================================*/

	static public function putData($table, $data, $id, $nameId){

		/*=============================================
		Validar el ID
		=============================================*/

		$response = GetModel::getDataFilter($table, $nameId, $nameId, $id, null,null,null,null);
		
		if(empty($response)){

			return null;

		}

		/*=============================================
		Actualizamos registros
		=============================================*/

		$set = "";

		foreach ($data as $key => $value) {
			
			$set .= $key." = :".$key.",";
			
		}

		$set = substr($set, 0, -1);

		$sql = "UPDATE $table SET $set WHERE $nameId = :$nameId";

		$link = Connection::connect();
		$stmt = $link->prepare($sql);

		foreach ($data as $key => $value) {

			$stmt->bindParam(":".$key, $data[$key], PDO::PARAM_STR);
		
		}

		$stmt->bindParam(":".$nameId, $id, PDO::PARAM_STR);

		if($stmt -> execute()){

			$response = array(

				"comment" => "The process was successful"
			);

			return $response;
		
		}else{

			return $link->errorInfo();

		}

	}

	/*=============================================
	Compare-and-set of one column: only writes while the stored value is
	still the one the caller read. Returns true only if a row changed.
	=============================================*/

	static public function putColumnIfUnchanged($table, $column, $expected, $newValue, $id, $nameId){

		foreach (array($table, $column, $nameId) as $identifier) {

			if(!preg_match('/^[A-Za-z0-9_]+$/', $identifier)){

				return false;
			}
		}

		$sql = "UPDATE $table SET $column = :new WHERE $nameId = :id AND $column = :expected";

		$stmt = Connection::connect()->prepare($sql);
		$stmt->bindValue(":new", $newValue, PDO::PARAM_STR);
		$stmt->bindValue(":id", $id, PDO::PARAM_STR);
		$stmt->bindValue(":expected", $expected, PDO::PARAM_STR);

		return $stmt->execute() && $stmt->rowCount() === 1;
	}

}
