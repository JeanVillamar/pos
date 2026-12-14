<?php

/*=============================================
Decides which request paths must never be served over HTTP:
generated invoices/PDFs/logs, certificates, configuration, workers,
server-side libraries and dependency manifests.
Used by router.php (php -S); cms/.htaccess mirrors these rules for Apache.
=============================================*/

class HttpGuard{

	const DENIED_DIRS = array(
		"xml", "certificados", "config", "workers", "lib", "xsd", "mail",
		"extensions", "generatepdffromxml", "controllers", "vendor"
	);

	static public function denied($uri){

		/* Not parse_url(): it treats "//xml/..." as a host name. */
		$path = strtok((string)$uri, "?#");

		if($path === false){
			return false;
		}

		$path = strtolower(rawurldecode($path));

		/* Normalise slashes and resolve "." / ".." so traversal can't dodge the rules. */
		$segments = array();

		foreach(explode("/", str_replace("\\", "/", $path)) as $segment){

			if($segment === "" || $segment === "."){
				continue;
			}

			if($segment === ".."){
				array_pop($segments);
				continue;
			}

			$segments[] = $segment;
		}

		if(empty($segments)){
			return false;
		}

		if(in_array($segments[0], self::DENIED_DIRS, true)){
			return true;
		}

		$file = end($segments);

		if($file[0] === "."){
			return true;
		}

		if(in_array($file, array("php_error_log", "firmado_log.txt", "composer.json", "composer.lock"), true)){
			return true;
		}

		return (bool)preg_match('/\.(log|jar|sql|p12|pem|key|bak)$/', $file);
	}
}
