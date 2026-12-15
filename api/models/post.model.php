<?php 

require_once "connection.php";

class PostModel{

	// Test seam: optional callable($sql) invoked right before execute()
	static public $beforeExecute = null;

	/*=============================================
	Peticion POST para crear datos de forma dinámica
	=============================================*/

	static public function postData($table, $data){

		$columns = "";
		$params = "";

		foreach ($data as $key => $value) {
			
			$columns .= $key.",";
			
			$params .= ":".$key.",";
			
		}

		$columns = substr($columns, 0, -1);
		$params = substr($params, 0, -1);


		$sql = "INSERT INTO $table ($columns) VALUES ($params)";

		$link = Connection::connect();

		try{

			$stmt = $link->prepare($sql);

			foreach ($data as $key => $value) {

				$stmt->bindParam(":".$key, $data[$key], PDO::PARAM_STR);
			
			}

			if(self::$beforeExecute !== null){

				call_user_func(self::$beforeExecute, $sql);

			}

			$ok = $stmt -> execute();

		}catch(PDOException $Exception){

			// The detail goes to the log only, never to the response
			error_log("PostModel insert failed: ".$Exception->getMessage());

			return false;

		}

		if($ok){

			$response = array(

				"lastId" => $link->lastInsertId(),
				"comment" => "The process was successful"
			);

			return $response;
		
		}else{

			return $link->errorInfo();

		}


	}

}