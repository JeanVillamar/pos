<?php

require_once "../config/env.php";

define('DIR', __DIR__);

ini_set("display_errors", getenv("APP_ENV") === "production" ? 0 : 1);
ini_set("log_errors",1);
ini_set("error_log", DIR."/php_error_log");

require_once "../controllers/template.controller.php";
require_once "../controllers/curl.controller.php";
require_once "../controllers/escape.helper.php";

/*=============================================
Solo administradores con sesión activa pueden subir o borrar
archivos: el disco se modifica antes de validar el token en la API.
=============================================*/

require_once "../controllers/ajaxguard.controller.php";
require_once "../controllers/uploadvalidator.controller.php";
AjaxGuard::enforce(AjaxGuard::BUILDER);

// Nothing below touches $_SESSION: release the session lock so a slow folder
// lookup or upload does not block the user's other requests (page navigation).
session_write_close();

class FilesController{

	/*=============================================
	Subir Archivos a los Servidores
	=============================================*/

	public $file;
	public $folder;
	public $token;

	public function ajaxUploadFiles(){

		$rutaCms = realpath(__DIR__ . "/..");
		$rutaProyecto = dirname($rutaCms);

		/*=============================================
		Traer info del folder
		=============================================*/

		$url = "folders?linkTo=id_folder&equalTo=".$this->folder;
		$method = "GET";
		$fields = array();

		$folder = CurlController::request($url,$method,$fields);

		if($folder->status == 200){

			$folder = $folder->results[0];

			/*=============================================
			Validar el peso máximo del archivo de acuerdo al servidor
			=============================================*/

			if($this->file["size"] > $folder->max_upload_folder){

				$response = array(

					"status" => 404,
					"error" => "Los archivos que pesan más de ".($folder->max_upload_folder/1000000)."MB no suben al servidor ".$folder->name_folder

				);

				echo json_encode($response);

				return;
			}

			/*=============================================
			Capturamos la extensión del archivo
			=============================================*/

			$extension = strtolower(pathinfo($this->file["name"], PATHINFO_EXTENSION));
			$nameFile = pathinfo($this->file["name"], PATHINFO_FILENAME);
			$uploadError = UploadValidator::check($this->file["tmp_name"], $extension);

			if($uploadError !== null){

				$response = array(

					"status" => 404,
					"error" => $uploadError

				);

				echo json_encode($response);

				return;
			}

			/*=============================================
			Creamos el nombre del archivo
			=============================================*/

			if($extension == "p12"){

					// Prefijo único: una subida nunca sobrescribe una firma existente
					$fileName = uniqid()."_".preg_replace("/[^A-Za-z0-9._-]/", "_", basename($this->file["name"]));

			}else{

				$fileName = uniqid().getdate()["seconds"].".".$extension;
			}
	
			/*=============================================
			Subiendo archivos al servidor propio
			=============================================*/

			if($this->folder == 1){

				/*=============================================
				Capturar ruta donde guardaremos el archivo
				=============================================*/

				if($extension == "p12"){

					$path = $rutaProyecto."/certificados/".$fileName;

					if(!file_exists($rutaProyecto."/certificados")){

						mkdir($rutaProyecto."/certificados", 0700, true);
					}

					$linkFile = "certificados/".$fileName;

				}else{

					$path = $rutaCms."/views/assets/files/".$fileName;
					$linkFile = rtrim($folder->url_folder, "/")."/views/assets/files/".$fileName;
				}

				/*=============================================
				Movemos archivo temporal a esa ruta
				=============================================*/

				if(move_uploaded_file($this->file["tmp_name"], $path)){

					if($extension == "p12"){
						chmod($path, 0600);
					}

					/*=============================================
					Subimos información de archivos a la base de datos
					=============================================*/

					$url = "files?token=".$this->token."&table=admins&suffix=admin";
					$method = "POST";
					$fields = array(

						"id_folder_file" => $this->folder,
						"extension_file" => $extension,
						"name_file" => $nameFile,
						"type_file" => $this->file["type"] ?: ($extension == "p12" ? "application/x-pkcs12" : "application/octet-stream"),
						"size_file" => $this->file["size"],
						"link_file" => $linkFile,
						"date_created_file" => date("Y-m-d")
					);

					$uploadData = CurlController::request($url,$method,$fields);

					if(isset($uploadData->status) && $uploadData->status == 200){

						/*=============================================
						Devolvemos la información a javascript
						=============================================*/

						$response = array(

							"status" => 200,
							"id_file" => $uploadData->results->lastId,
							// Both values are inserted into HTML by fms.js (href/copy attributes
							// and element text), so they leave here already escaped for that.
							"link" => pos_url($fields["link_file"]),
							"reduce_link" => pos_html(TemplateController::reduceText($fields["link_file"],35))."...",
							"date" => $fields["date_created_file"].", ".date("H:m:s")

						);

						echo json_encode($response);

					}else{

						$apiError = "Sin respuesta del API";

						if(isset($uploadData->results)){

							$apiError = is_string($uploadData->results)
								? $uploadData->results
								: json_encode($uploadData->results);
						}

						$response = array(

							"status" => 404,
							"error" => "El archivo se guardó, pero no se pudo registrar en la base de datos: ".$apiError

						);

						echo json_encode($response);
					}

				}else{

					$response = array(

						"status" => 404,
						"error" => "No se pudo mover el archivo al servidor"

					);

					echo json_encode($response);
				}

			}else{

				$response = array(

					"status" => 404,
					"error" => "El servidor seleccionado no está disponible para esta subida"

				);

				echo json_encode($response);
			}
		
		}else{

			$response = array(

				"status" => 404,
				"error" => "No se encontró la configuración del servidor de archivos"

			);

			echo json_encode($response);
		}
	
	}

	/*=============================================
	Calcular el peso total de archivos de un folder
	=============================================*/

	public $idFolder;

	public function updateServer(){

		/*=============================================
		Traer todos los archivos vinculados al folder
		=============================================*/

		$url = "files?linkTo=id_folder_file&equalTo=".$this->idFolder."&select=size_file";
		$method = "GET";
		$fields = array();

		$files = CurlController::request($url,$method,$fields);

		if($files->status == 200){

			$files = $files->results;
			$totalSize = 0;
			$countFiles = 0;

			foreach ($files as $key => $value) {
				
				$totalSize += $value->size_file;
				$countFiles++;

				if($countFiles == count($files)){

					/*=============================================
					Actualizar Folders
					=============================================*/

					$url = 	"folders?id=".$this->idFolder."&nameId=id_folder&token=".$this->token."&table=admins&suffix=admin";
					$method = "PUT";
					$fields = "total_folder=".$totalSize;

					$folders = CurlController::request($url,$method,$fields);

					if($folders->status == 200){

						echo $folders->status;
					}
				}
			}
		}


	}

	/*=============================================
	Eliminar archivo del servidor y de la BD
	=============================================*/

	public $idFileDelete;
	public $idFolderDelete;

	public function deleteFile(){

		$rutaCms = realpath(__DIR__ . "/..");
		$rutaProyecto = dirname($rutaCms);

		/*=============================================
		Traer la data del archivo
		=============================================*/

		$url = "files?linkTo=id_file&equalTo=".$this->idFileDelete;
		$method = "GET";
		$fields = array();

		$getFile = CurlController::request($url, $method, $fields);

		if($getFile->status == 200){

			$getFile = $getFile->results[0];

		}

		/*=============================================
		Traer la data del folder
		=============================================*/

		$url = "folders?linkTo=id_folder&equalTo=".$this->idFolderDelete;

		$getFolder = CurlController::request($url, $method, $fields);

		if($getFolder->status == 200){

			$getFolder = $getFolder->results[0];

		}

		/*=============================================
		Eliminando archivo del servidor local
		=============================================*/

		if($this->idFolderDelete == 1){

			/*=============================================
			Borrar archivo del servidor
			=============================================*/
			$pathUrl = parse_url($getFile->link_file, PHP_URL_PATH);
			$pathUrl = $pathUrl ? ltrim($pathUrl, "/") : "";
			$pathFile = "";

			if($pathUrl){

				if(strpos($pathUrl, "certificados/") === 0){

					$pathFile = $rutaProyecto."/".$pathUrl;

				}else{

					$pathFile = $rutaCms."/".$pathUrl;
				}
			}

			if(file_exists($pathFile)){

				unlink($pathFile);
			}
			
		}

		/*=============================================
		Actualizar capacidad total del servidor
		=============================================*/

		$url = "folders?id=".$this->idFolderDelete."&nameId=id_folder&token=".$this->token."&table=admins&suffix=admin";
		$method = "PUT";
		$fields = "total_folder=".$getFolder->total_folder-$getFile->size_file;

		$updateFolder = CurlController::request($url,$method,$fields);

		/*=============================================
		Eliminar registro de la base de datos
		=============================================*/

		$url = "files?id=".$this->idFileDelete."&nameId=id_file&token=".$this->token."&table=admins&suffix=admin";
		$method = "DELETE";
		$fields = array();

		$deleteFile = CurlController::request($url,$method,$fields);

		if($updateFolder->status == 200 && $deleteFile->status == 200){

			echo $deleteFile->status;
		}

	}

	/*=============================================
	Actualizar el nombre del Archivo
	=============================================*/

	public $name;
	public $idFile;

	public function updateName(){


		$url = "files?id=".$this->idFile."&nameId=id_file&token=".$this->token."&table=admins&suffix=admin";
		$method = "PUT";
		$fields = "name_file=".$this->name;

		$update = CurlController::request($url,$method,$fields);

		if($update->status == 200){

			echo $update->status;
		} 
	}

	/*=============================================
	Función para cargar archivos
	=============================================*/

	public $search;
	public $sortBy;
	public $filterBy;
	public $arrayFolders;
	public $startAt;
	public $endAt;

	public function loadFiles(){

		$htmlList = "";
		$htmlGrid = "";
		$load = array();

		if(count(json_decode($this->arrayFolders)) == 5){
			
			if($this->filterBy == "ALL"){
		
				if(!empty($this->search)){

					$url = "relations?rel=files,folders&type=file,folder&linkTo=name_file&search=".urlencode($this->search)."&orderBy=".explode("-",$this->sortBy)[0]."&orderMode=".explode("-",$this->sortBy)[1]."&startAt=".$this->startAt."&endAt=".$this->endAt;

				
				}else{

					$url = "relations?rel=files,folders&type=file,folder&orderBy=".explode("-",$this->sortBy)[0]."&orderMode=".explode("-",$this->sortBy)[1]."&startAt=".$this->startAt."&endAt=".$this->endAt;

				}

			}else{

				if(!empty($this->search)){

					$url = "relations?rel=files,folders&type=file,folder&linkTo=name_file,type_file&search=".urlencode($this->search).",".urlencode($this->filterBy)."&orderBy=".explode("-",$this->sortBy)[0]."&orderMode=".explode("-",$this->sortBy)[1]."&startAt=".$this->startAt."&endAt=".$this->endAt;

				
				}else{

					$url = "relations?rel=files,folders&type=file,folder&linkTo=type_file&equalTo=".urlencode($this->filterBy)."&orderBy=".explode("-",$this->sortBy)[0]."&orderMode=".explode("-",$this->sortBy)[1]."&startAt=".$this->startAt."&endAt=".$this->endAt;

				}
			}

			$method = "GET";
			$fields = array();

			$loadFolders = CurlController::request($url,$method,$fields);

			if($loadFolders->status == 200){

				$load = $loadFolders->results;

			}

		}else{

			foreach (json_decode($this->arrayFolders) as $key => $value) {
				
				if($this->filterBy == "ALL"){
		
					if(!empty($this->search)){

						$url = "relations?rel=files,folders&type=file,folder&linkTo=name_file,id_folder&search=".urlencode($this->search).",".$value."&orderBy=".explode("-",$this->sortBy)[0]."&orderMode=".explode("-",$this->sortBy)[1]."&startAt=".$this->startAt."&endAt=".$this->endAt;

					
					}else{

						$url = "relations?rel=files,folders&type=file,folder&linkTo=id_folder&equalTo=".$value."&orderBy=".explode("-",$this->sortBy)[0]."&orderMode=".explode("-",$this->sortBy)[1]."&startAt=".$this->startAt."&endAt=".$this->endAt;

					}

				}else{

					if(!empty($this->search)){

						$url = "relations?rel=files,folders&type=file,folder&linkTo=name_file,type_file,id_folder&search=".urlencode($this->search).",".urlencode($this->filterBy).",".$value."&orderBy=".explode("-",$this->sortBy)[0]."&orderMode=".explode("-",$this->sortBy)[1]."&startAt=".$this->startAt."&endAt=".$this->endAt;

					
					}else{

						$url = "relations?rel=files,folders&type=file,folder&linkTo=type_file,id_folder&equalTo=".urlencode($this->filterBy).",".$value."&orderBy=".explode("-",$this->sortBy)[0]."&orderMode=".explode("-",$this->sortBy)[1]."&startAt=".$this->startAt."&endAt=".$this->endAt;

					}
				}

				$method = "GET";
				$fields = array();

				$loadFolders = CurlController::request($url,$method,$fields);

				if($loadFolders->status == 200){

					$load = array_merge($load, $loadFolders->results);

				}


			}

		}

		$countFiles = 0;

		if(!empty($load)){

			foreach ($load as $key => $value) {

				$countFiles++;

				/*=============================================
				Organizar la vista de la lista
				=============================================*/

				$pathList = TemplateController::returnThumbnailList($value);

				$htmlList .= '<tr style="height:100px">

						<td>
							'.$pathList.'
						</td>

						<td class="align-middle">
							<div class="input-group">
								<input type="text" class="form-control changeName" value="'.pos_html($value->name_file).'" idFile="'.(int)$value->id_file.'">
								<span class="input-group-text">.'.pos_html($value->extension_file).'</span>
							</div>
						</td>

						<td class="align-middle">'.number_format($value->size_file/1000000,2).' MB</td>

						<td class="align-middle">
							<span class="badge bg-dark rounded px-3 py-2 text-white">'.pos_html($value->name_folder).'</span>
						</td>

						<td class="align-middle">
							<a href="'.pos_url($value->link_file).'" target="_blank">
								'.pos_html(TemplateController::reduceText($value->link_file,35)).'...
								<i class="bi bi-box-arrow-up-right ps-2 btn"></i>
							</a>
						</td>

						<td class="align-middle">'.pos_html($value->date_updated_file).'</td>

						<td class="align-middle">
						  <svg class="bi bi-copy copyLink" copy="'.pos_html($value->link_file).'" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" style="cursor:pointer">
							  <path fill-rule="evenodd" d="M4 2a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2zm2-1a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1V2a1 1 0 0 0-1-1zM2 5a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1v-1h1v1a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h1v1z"/>
							</svg>
						  <i class="bi bi-trash ps-2 btn deleteFile" idFile="'.(int)$value->id_file.'" idFolder="'.(int)$value->id_folder.'" mode="list"></i>
						</td>

					</tr>';

				/*=============================================
				Organizar la vista de la cuadrícula
				=============================================*/

				$pathGrid = TemplateController::returnThumbnailGrid($value);

				$htmlGrid .= '<div class="col">
	 			
				 			<div class="card rounded p-3 border-0 shadow my-3">
				 				
				 				<div class="card-header bg-white border-0 p-0">
				 					
				 					<div class="d-flex justify-content-between mb-2">
				 						
				 						<div class="bg-white">
				 							<a href="'.pos_url($value->link_file).'" target="_blank">
											<i class="bi bi-box-arrow-up-right ps-2 btn p-0"></i>
											</a>
										</div>

										<div class="bg-white m-0">
											<svg  class="bi bi-copy copyLink" copy="'.pos_html($value->link_file).'" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" style="cursor:pointer">
												<path fill-rule="evenodd" d="M4 2a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2zm2-1a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1V2a1 1 0 0 0-1-1zM2 5a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1v-1h1v1a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h1v1z"/>
											</svg>
											<i class="bi bi-trash p-0 ps-2 btn deleteFile" idFile="'.(int)$value->id_file.'" idFolder="'.(int)$value->id_folder.'" mode="grid"></i>
										</div>

				 					</div>
				 				</div>

				 				'.$pathGrid.'

				 				<div class="card-body p-1">
				 					
				 					<p class="card-text">
				 						
				 						<div class="input-group">
											<input type="text" class="form-control changeName" value="'.pos_html($value->name_file).'" idFile="'.(int)$value->id_file.'">
											<span class="input-group-text">.'.pos_html($value->extension_file).'</span>
										</div>

										<div class="d-flex justify-content-between mt-3">

											<div class="bg-white">
												<p class="small mt-1">'.number_format($value->size_file/1000000,2).' MB</p>
											</div>

											<div class="bg-white m-0">
												<span class="badge bg-dark border rounded px-3 py-2 text-white">'.pos_html($value->name_folder).'</span>
											</div>
										</div>

										<h6 class="float-end my-0 py-0">
											<small>'.pos_html($value->date_updated_file).'</small>
										</h6>

				 					</p>

				 				</div>

				 			</div>

				 		</div>';

				/*=============================================
				Finaliza el recorrido Foreach
				=============================================*/

				if($countFiles == count($load)){

					$response = array(

						"htmlList" => $htmlList,
						"htmlGrid" => $htmlGrid

					);

					echo json_encode($response);

				}
			}

		}else{

			$response = array(

				"htmlList" => $htmlList,
				"htmlGrid" => $htmlGrid

			);

			echo json_encode($response);

		}

	}


}

/*=============================================
Subir Archivos a los Servidores
=============================================*/

if(isset($_FILES["file"])){

	$ajax = new FilesController();
	$ajax -> file = $_FILES["file"];
	$ajax -> folder  = $_POST["folder"];
	$ajax -> token = AjaxGuard::token();
	$ajax -> ajaxUploadFiles();

}

/*=============================================
Calcular el peso total de archivos de un folder
=============================================*/

if(isset($_POST["idFolder"])){

	$ajax = new FilesController();
	$ajax -> idFolder  = $_POST["idFolder"];
	$ajax -> token = AjaxGuard::token();
	$ajax -> updateServer();

}

/*=============================================
Eliminar archivo del servidor y de la BD
=============================================*/

if(isset($_POST["idFolderDelete"])){

	$ajax = new FilesController();
	$ajax -> idFileDelete  = $_POST["idFileDelete"];
	$ajax -> idFolderDelete  = $_POST["idFolderDelete"];
	$ajax -> token = AjaxGuard::token();
	$ajax -> deleteFile();

}

/*=============================================
Actualizar el nombre del Archivo
=============================================*/

if(isset($_POST["name"])){

	$ajax = new FilesController();
	$ajax -> name  = $_POST["name"];
	$ajax -> idFile  = $_POST["idFile"];
	$ajax -> token = AjaxGuard::token();
	$ajax -> updateName();

}

/*=============================================
Función para cargar archivos
=============================================*/

if(isset($_POST["search"])){

	$ajax = new FilesController();
	$ajax -> search = $_POST["search"];
	$ajax -> sortBy = $_POST["sortBy"];
	$ajax -> filterBy = $_POST["filterBy"];
	$ajax -> arrayFolders = $_POST["arrayFolders"];
	$ajax -> startAt = $_POST["startAt"];
	$ajax -> endAt = $_POST["endAt"];
	$ajax -> loadFiles();

}
