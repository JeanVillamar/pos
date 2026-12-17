<?php

require_once "get.model.php";
require_once __DIR__ . "/../config/env.php";

class Connection{

	/*=============================================
	Información de la base de datos
	=============================================*/

	static public function infoDatabase(){

		$infoDB = array(

			"host" => getenv("DB_HOST") ?: "localhost",
			"database" => getenv("DB_DATABASE"),
			"user" => getenv("DB_USER"),
			"pass" => getenv("DB_PASS")

		);

		return $infoDB;

	}

	/*=============================================
	APIKEY
	=============================================*/

	static public function apikey(){

		return getenv("API_TOKEN");

	}

	/*=============================================
	Acceso público
	=============================================*/
	
	static public function publicAccess(){
		//aqui se colocaría las tablas que queramos que sean de acceso público, por ejemplo ['clients'], pero no colocaremos nada dado que queremos que solo se accedan mediante el logeo.
		$tables = [""];

		return $tables;

	}

	/*=============================================
	Conexión a la base de datos
	=============================================*/

	// One connection for the whole request
	static private $link = null;

	static public function connect(){

		if(self::$link !== null){ return self::$link; }

		try{

			$link = new PDO(
				"mysql:host=".Connection::infoDatabase()["host"].";dbname=".Connection::infoDatabase()["database"],
				Connection::infoDatabase()["user"], 
				Connection::infoDatabase()["pass"]
			);

			$link->exec("set names utf8");

		}catch(PDOException $e){

			die("Error: ".$e->getMessage());

		}

		return self::$link = $link;

	}

	/*=============================================
	Validar existencia de una tabla en la bd
	=============================================*/

	static public function getColumnsData($table, $columns){

		/*=============================================
		Traer el nombre de la base de datos
		=============================================*/

		$database = Connection::infoDatabase()["database"];

		/*=============================================
		Traer todas las columnas de una tabla
		=============================================*/

		$stmt = Connection::connect()
		->prepare("SELECT COLUMN_NAME AS item FROM information_schema.columns WHERE table_schema = :database AND table_name = :table");
		$stmt->execute([":database" => $database, ":table" => $table]);
		$validate = $stmt->fetchAll(PDO::FETCH_OBJ);

		/*=============================================
		Validamos existencia de la tabla
		=============================================*/

		if(empty($validate)){

			return null;

		}else{

			/*=============================================
			Ajuste de selección de columnas globales
			=============================================*/

			if($columns[0] == "*"){
				
				array_shift($columns);

			}

			/*=============================================
			Validamos existencia de columnas
			=============================================*/

			$sum = 0;
				
			foreach ($validate as $key => $value) {

				$sum += in_array($value->item, $columns);	
				
						
			}



			return $sum == count($columns) ? $validate : null;
			
			
			
		}

	}

	/*=============================================
	Generar Token de Autenticación
	=============================================*/

	static public function jwt($id, $email){

		$time = time();

		$token = array(

			"iat" =>  $time,//Tiempo en que inicia el token
			"exp" => $time + (60*60*24), // Tiempo en que expirará el token (1 día)
			"data" => [

				"id" => $id,
				"email" => $email
			]

		);

		return $token;
	}

	/*=============================================
	Validar el token de seguridad
	=============================================*/

	static public function tokenValidate($token,$table,$suffix){

		/*=============================================
		Traemos el usuario de acuerdo al token
		=============================================*/
		$user = GetModel::trusted(function() use ($table, $suffix, $token){

			return GetModel::getDataFilter($table, "token_exp_".$suffix, "token_".$suffix, $token, null,null,null,null);

		});
		
		if(!empty($user)){

			/*=============================================
			Validamos que el token no haya expirado
			=============================================*/	

			$time = time();

			if($time < $user[0]->{"token_exp_".$suffix}){

				return "ok";

			}else{

				return "expired";
			}

		}else{

			return "no-auth";

		}

	}

}