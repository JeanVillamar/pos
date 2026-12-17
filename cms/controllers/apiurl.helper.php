<?php

/*=============================================
Builders for the pieces of an API URL that come from the request.
The CMS calls the API with a string URL, so a raw "1&token=x" would add
parameters. Pick the helper that matches the value:

  int()      numeric ids                       -> "12"
  value()    free text (one value)             -> rawurlencode
  csv()      comma separated list of values    -> each item encoded, commas kept
  intCsv()   comma separated list of ids       -> each item cast to int
  name()     table / column identifiers        -> [A-Za-z0-9_]+ or ""
  sort()     "column-MODE" from the UI         -> orderBy=..&orderMode=..

Never pass a value that is already encoded (it would be encoded twice);
read it from $_POST/$_GET (PHP has decoded it) or decode it first.
The API splits multi-value parameters on "," after PHP decodes them, so a
literal comma inside one value cannot be expressed (and never could).
=============================================*/
class ApiUrl{

	static public function int($value){

		return is_scalar($value) ? (string)(int)$value : "0";

	}

	static public function value($value){

		return rawurlencode(is_scalar($value) ? (string)$value : "");

	}

	static public function csv($value){

		return implode(",", array_map(array(self::class, "value"), explode(",", is_scalar($value) ? (string)$value : "")));

	}

	static public function intCsv($value){

		return implode(",", array_map(array(self::class, "int"), explode(",", is_scalar($value) ? (string)$value : "")));

	}

	static public function name($value){

		return (is_string($value) && preg_match('/^\w+$/D', $value)) ? $value : "";

	}

	static public function sort($sortBy){

		$parts = explode("-", is_string($sortBy) ? $sortBy : "");
		$column = self::name($parts[0]);
		$mode = strtoupper($parts[1] ?? "");

		if($column === "" || count($parts) !== 2 || ($mode !== "ASC" && $mode !== "DESC")){

			return "orderBy=&orderMode=";

		}

		return "orderBy=".$column."&orderMode=".$mode;

	}

}
