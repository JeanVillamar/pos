<?php 

require_once "models/get.model.php";
require_once "models/post.model.php";
require_once "models/connection.php";

require_once "vendor/autoload.php";
use Firebase\JWT\JWT;

require_once "models/put.model.php";

class PostController{

	/*=============================================
	Firmar el token de sesión con una clave aleatoria propia.
	La API no verifica la firma (busca el token exacto en BD), así
	que no hay secreto compartido que proteger: lo que importa es
	que el token no se pueda reconstruir con id + email + hora.
	=============================================*/

	static public function signToken($payload){

		return JWT::encode($payload, bin2hex(random_bytes(32)), 'HS256');

	}

	/*=============================================
	Peticion POST para crear datos
	=============================================*/

	static public function postData($table, $data){

		$response = PostModel::postData($table, $data);
		
		$return = new PostController();
		$return -> fncResponse($response,null,null);

	}

	/*=============================================
	Peticion POST para registrar usuario
	=============================================*/

	/*=============================================
	bcrypt throws ValueError on a NUL byte and password_verify()
	stops reading at it, so such passwords are rejected up front
	=============================================*/

	static public function isHashablePassword($password){

		return is_string($password) && strpos($password, "\0") === false;
	}

	static public function postRegister($table, $data, $suffix){

		if(isset($data["password_".$suffix]) && $data["password_".$suffix] != null){

			if(!self::isHashablePassword($data["password_".$suffix])){

				$return = new PostController();
				$return -> fncResponse(null, "Invalid password", $suffix);
				return;
			}

			$crypt = password_hash($data["password_".$suffix], PASSWORD_DEFAULT);

			$data["password_".$suffix] = $crypt;

			$response = PostModel::postData($table, $data);

			$return = new PostController();
			$return -> fncResponse($response,null,$suffix);

		}else{

			/*=============================================
			Registro de usuarios desde APP externas
			=============================================*/

			$response = PostModel::postData($table, $data);

			if($response === false){

				$return = new PostController();
				$return -> fncResponse(false,null,$suffix);
				return;

			}

			if(isset($response["comment"]) && $response["comment"] == "The process was successful" ){

				/*=============================================
				Validar que el usuario exista en BD
				=============================================*/

				$response = GetModel::trusted(function() use ($table, $suffix, $data){

			return GetModel::getDataFilter($table, "*", "email_".$suffix, $data["email_".$suffix], null,null,null,null);

		});
				
				if(!empty($response)){		

					$token = Connection::jwt($response[0]->{"id_".$suffix}, $response[0]->{"email_".$suffix});

					$jwt = self::signToken($token);

					/*=============================================
					Actualizamos la base de datos con el Token del usuario
					=============================================*/

					$data = array(

						"token_".$suffix => $jwt,
						"token_exp_".$suffix => $token["exp"]

					);

					$update = PutModel::putData($table, $data, $response[0]->{"id_".$suffix}, "id_".$suffix);

					if($update === false){

						$return = new PostController();
						$return -> fncResponse(false,null,$suffix);
						return;

					}

					if(isset($update["comment"]) && $update["comment"] == "The process was successful" ){

						$response[0]->{"token_".$suffix} = $jwt;
						$response[0]->{"token_exp_".$suffix} = $token["exp"];

						$return = new PostController();
						$return -> fncResponse($response, null,$suffix);

					}

				}


			}


		}

	}

	/*=============================================
	Peticion POST para login de usuario
	=============================================*/

	static public function postLogin($table, $data, $suffix){

		/*=============================================
		Validar que el usuario exista en BD
		=============================================*/

		$response = GetModel::trusted(function() use ($table, $suffix, $data){

			return GetModel::getDataFilter($table, "*", "email_".$suffix, $data["email_".$suffix], null,null,null,null);

		});
		
		if(!empty($response)){	

			/*=============================================
			Un admin sin contraseña registrada no puede entrar:
			la rama sin contraseña es solo para usuarios de apps externas
			=============================================*/

			if($suffix == "admin" && empty($response[0]->{"password_".$suffix})){

				$return = new PostController();
				$return -> fncResponse(null, "Wrong password", $suffix);
				return;

			}

			if($response[0]->{"password_".$suffix} != null)	{
			
				/*=============================================
				Encriptamos la contraseña
				=============================================*/

				/*=============================================
				password_verify acepta tanto los hashes nuevos como los
				heredados ($2a$07$ con sal fija). Los heredados se
				reemplazan por un hash actual al iniciar sesión.
				=============================================*/

				$plain = (string)$data["password_".$suffix];
				$stored = $response[0]->{"password_".$suffix};

				if($plain !== "" && self::isHashablePassword($plain) && password_verify($plain, $stored)){

					$token = Connection::jwt($response[0]->{"id_".$suffix}, $response[0]->{"email_".$suffix});

					$jwt = self::signToken($token);

					/*=============================================
					Actualizamos la base de datos con el Token del usuario
					=============================================*/

					$data = array(

						"token_".$suffix => $jwt,
						"token_exp_".$suffix => $token["exp"]

					);

					$update = PutModel::putData($table, $data, $response[0]->{"id_".$suffix}, "id_".$suffix);

					if($update === false){

						$return = new PostController();
						$return -> fncResponse(false,null,$suffix);
						return;

					}

					if(isset($update["comment"]) && $update["comment"] == "The process was successful" ){

						/*=============================================
						Rehash only while the stored hash is still the one just
						verified: a password changed concurrently must not be
						overwritten with a hash of the old password.
						=============================================*/

						if(password_needs_rehash($stored, PASSWORD_DEFAULT)){

							PutModel::putColumnIfUnchanged($table, "password_".$suffix, $stored, password_hash($plain, PASSWORD_DEFAULT), $response[0]->{"id_".$suffix}, "id_".$suffix);
						}

						$response[0]->{"token_".$suffix} = $jwt;
						$response[0]->{"token_exp_".$suffix} = $token["exp"];

						$return = new PostController();
						$return -> fncResponse($response, null,$suffix);

					}
					
					
				}else{

					$response = null;
					$return = new PostController();
					$return -> fncResponse($response, "Wrong password",$suffix);

				}

			}else{

				/*=============================================
				Actualizamos el token para usuarios logueados desde app externas
				=============================================*/

				$token = Connection::jwt($response[0]->{"id_".$suffix}, $response[0]->{"email_".$suffix});

				$jwt = self::signToken($token);				

				$data = array(

					"token_".$suffix => $jwt,
					"token_exp_".$suffix => $token["exp"]

				);

				$update = PutModel::putData($table, $data, $response[0]->{"id_".$suffix}, "id_".$suffix);

				if($update === false){

					$return = new PostController();
					$return -> fncResponse(false,null,$suffix);
					return;

				}

				if(isset($update["comment"]) && $update["comment"] == "The process was successful" ){

					$response[0]->{"token_".$suffix} = $jwt;
					$response[0]->{"token_exp_".$suffix} = $token["exp"];

					$return = new PostController();
					$return -> fncResponse($response, null,$suffix);

				}

			}

		}else{

			$response = null;
			$return = new PostController();
			$return -> fncResponse($response, "Wrong email",$suffix);

		}


	}

	/*=============================================
	Respuestas del controlador
	=============================================*/

	static public function statusFor($response){

		if($response === false){ return 500; }

		return !empty($response) ? 200 : 404;

	}

	public function fncResponse($response,$error,$suffix){

		if($response === false){

			$json = array(

				'status' => 500,
				'results' => 'Internal Server Error',
				'method' => 'post'

			);

		}else if(!empty($response)){

			/*=============================================
			Quitamos la contraseña de la respuesta
			=============================================*/

			if(isset($response[0]->{"password_".$suffix})){

				unset($response[0]->{"password_".$suffix});

			}

			// Recovery code and ChatGPT key never travel in a login/register response
			foreach (array("scode_", "chatgpt_") as $prefix) {

				unset($response[0]->{$prefix.$suffix});

			}

			$json = array(

				'status' => 200,
				'results' => $response

			);

		}else{

			if($error != null){

				$json = array(
					'status' => 400,
					"results" => $error
				);

			}else{

				$json = array(

					'status' => 404,
					'results' => 'Not Found',
					'method' => 'post'

				);
			}

		}

		echo json_encode($json, http_response_code($json["status"]));

	}

}