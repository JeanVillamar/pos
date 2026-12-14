<?php

/*=============================================
Validates an uploaded file by extension AND by its real content.
SVG is not allowed: it is served from the docroot and can carry scripts.
=============================================*/

class UploadValidator{

	const ALLOWED = array(
		"jpg"  => array("image/jpeg"),
		"jpeg" => array("image/jpeg"),
		"png"  => array("image/png"),
		"gif"  => array("image/gif"),
		"webp" => array("image/webp"),
		"mp4"  => array("video/mp4"),
		"mov"  => array("video/quicktime"),
		"avi"  => array("video/x-msvideo", "video/avi"),
		"webm" => array("video/webm"),
		"mp3"  => array("audio/mpeg", "audio/mp3"),
		"wav"  => array("audio/x-wav", "audio/wav", "audio/wave"),
		"ogg"  => array("audio/ogg", "video/ogg", "application/ogg"),
		"pdf"  => array("application/pdf"),
		"zip"  => array("application/zip"),
		"p12"  => array("application/octet-stream", "application/x-pkcs12")
	);

	/* Returns null when the file is acceptable, or an error message. */
	static public function check($tmpPath, $extension){

		$extension = strtolower((string)$extension);

		if(!isset(self::ALLOWED[$extension])){
			return "El formato de archivo que intenta subir no es permitido";
		}

		if(!is_file($tmpPath)){
			return "No se recibió el archivo";
		}

		$mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmpPath);

		if(!in_array($mime, self::ALLOWED[$extension], true)){
			return "El contenido del archivo no corresponde a su extensión";
		}

		/* A PKCS#12 file is DER: it must start with an ASN.1 SEQUENCE (0x30). */
		if($extension == "p12"){
			$head = file_get_contents($tmpPath, false, null, 0, 1);
			if($head !== "\x30"){
				return "El certificado no tiene formato PKCS#12";
			}
		}

		return null;
	}
}
