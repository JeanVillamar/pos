<?php

/*=============================================
Builders for the pieces of an API URL that come from the request.
The CMS calls the API with a string URL, so a raw "1&token=x" would add
parameters. Pick the helper that matches the value:

  int()      numeric ids                       -> "12"
  value()    free text (one value)             -> rawurlencode
  term()     text of a search                  -> LIKE pattern, encoded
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

	/*=============================================
	Text typed in a search, for a LIKE. Some rows were stored with urlencode()
	("Mu%C3%B1oz+L%C3%B3pez"), so a text with accents or signs is sent in both forms,
	separated by \x1F: the API finds the rows with any of them. "_" is any character:
	it stands for a space and, in the encoded form, for what changes between a capital
	letter and a small one. A comma goes as \x1E, because the API splits by commas.
	=============================================*/
	static public function term($value){

		$text = mb_scrub(is_scalar($value) ? trim((string)$value) : "", "UTF-8");
		$plain = "";
		$encoded = "";

		foreach (mb_str_split($text, 1, "UTF-8") as $char) {

			if(preg_match('/^(\s|[A-Za-z0-9.-])$/u', $char)){

				$char = preg_match('/^\s$/u', $char) ? "_" : $char;
				$plain .= $char;
				$encoded .= $char;

				continue;

			}

			$plain .= strtr($char, array("," => "\x1E", "%" => "\\%", "_" => "\\_", "\\" => "\\\\"));

			if($char === "_"){ $encoded .= "\\_"; continue; }

			$small = urlencode(mb_strtolower($char, "UTF-8"));
			$capital = urlencode(mb_strtoupper($char, "UTF-8"));

			if(strlen($small) !== strlen($capital)){ $small = $capital = urlencode($char); }

			foreach (str_split($small) as $i => $byte) {

				$encoded .= $byte !== $capital[$i] ? "_" : ($byte === "%" ? "\\%" : $byte);

			}

		}

		return rawurlencode($plain === $encoded ? $plain : $plain."\x1F".$encoded);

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
