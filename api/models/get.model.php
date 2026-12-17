<?php

require_once "connection.php";
require_once "sensitivecolumns.php";

/*=============================================
Every value that comes from the request is bound with PDO placeholders.
Identifiers (tables, columns, join types, ORDER BY) cannot be bound, so
they are validated against the real schema (information_schema) and
rejected (null response) when they do not exist. ORDER BY direction is
limited to ASC/DESC and LIMIT values are cast to non-negative integers.
=============================================*/

class GetModel{

	/*=============================================
	Columns of a table, read from the schema (null if it does not exist)
	=============================================*/

	static private $columnsCache = array();

	// Test seam: optional callable($sql, $params) invoked right before execute()
	static public $beforeExecute = null;

	// Roles that issue (and therefore sign) invoices; cashiers are editors
	const INVOICING_ROLES = array("superadmin", "admin", "editor");

	// Roles of the page builder, where the ChatGPT key is used (AjaxGuard::BUILDER)
	const BUILDER_ROLES = array("superadmin", "admin");

	// Secret columns (SensitiveColumns) are hidden unless an internal caller opts in.
	static private $trusted = false;

	/*=============================================
	Run $callback with secret columns visible (token validation, login).
	The scope is always restored, even when the callback throws.
	=============================================*/

	static public function trusted($callback){

		$previous = self::$trusted;
		self::$trusted = true;

		try{

			return $callback();

		}finally{

			self::$trusted = $previous;

		}

	}

	/*=============================================
	Columns a request may read, filter by or sort by
	=============================================*/

	static private function visibleColumns($table){

		$columns = self::tableColumns($table);

		if($columns === null || self::$trusted){

			return $columns;

		}

		return array_values(array_diff($columns, SensitiveColumns::forTable($table)));

	}

	static private function hasHiddenColumns($tables){

		if(self::$trusted){ return false; }

		foreach (array_keys($tables) as $table) {

			if(!empty(SensitiveColumns::forTable($table))){ return true; }

		}

		return false;

	}

	static private function tableColumns($table){

		if(!is_string($table) || !preg_match('/^\w+$/', $table)){

			return null;

		}

		if(!array_key_exists($table, self::$columnsCache)){

			$stmt = Connection::connect()->prepare(
				"SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = :database AND table_name = :table ORDER BY ORDINAL_POSITION"
			);
			$stmt->execute([":database" => Connection::infoDatabase()["database"], ":table" => $table]);
			$columns = $stmt->fetchAll(PDO::FETCH_COLUMN);

			self::$columnsCache[$table] = empty($columns) ? null : $columns;

		}

		return self::$columnsCache[$table];

	}

	/*=============================================
	Validate a comma separated list of columns against the given tables
	($tables = table name => list of columns). Accepts "col", "table.col",
	and "*" / "table.*" when $allowStar. Returns the safe list or null.
	=============================================*/

	static private function validColumns($list, $tables, $allowStar = false){

		if(!is_string($list) || $list === ""){

			return null;

		}

		$safe = array();
		$expand = $allowStar && self::hasHiddenColumns($tables);

		foreach (explode(",", $list) as $item) {

			if($item === "*"){

				if(!$allowStar){ return null; }

				// "*" would also return the hidden columns: list the visible ones instead
				if($expand){

					foreach ($tables as $table => $columns) {

						foreach ($columns as $column) { $safe[] = $table.".".$column; }

					}

					continue;

				}

			}else if(preg_match('/^(\w+)\.(\w+|\*)$/', $item, $m)){

				if(!isset($tables[$m[1]]) || ($m[2] === "*" ? !$allowStar : !in_array($m[2], $tables[$m[1]], true))){

					return null;

				}

				if($m[2] === "*" && $expand){

					foreach ($tables[$m[1]] as $column) { $safe[] = $m[1].".".$column; }

					continue;

				}

			}else if(preg_match('/^\w+$/', $item)){

				$found = false;

				foreach ($tables as $columns) {

					if(in_array($item, $columns, true)){ $found = true; break; }

				}

				if(!$found){ return null; }

			}else{

				return null;

			}

			$safe[] = $item;

		}

		return implode(",", $safe);

	}

	/*=============================================
	Relations: validate tables and build the INNER JOINs.
	Returns [tables map, FROM sql] or null.
	=============================================*/

	static private function relationFrom($rel, $type){

		$relArray = explode(",", (string)$rel);
		$typeArray = explode(",", (string)$type);

		if(count($relArray) < 2 || count($typeArray) < count($relArray)){

			return null;

		}

		$tables = array();

		foreach ($relArray as $table) {

			$columns = self::visibleColumns($table);

			if($columns === null){ return null; }

			$tables[$table] = $columns;

		}

		foreach ($typeArray as $suffix) {

			if(!preg_match('/^\w+$/', $suffix)){ return null; }

		}

		$from = $relArray[0]." ";

		foreach ($relArray as $key => $value) {

			if($key > 0){

				$from .= "INNER JOIN ".$value." ON ".$relArray[0].".id_".$typeArray[$key]."_".$typeArray[0]." = ".$value.".id_".$typeArray[$key]." ";

			}

		}

		return array($tables, $from);

	}

	/*=============================================
	ORDER BY / LIMIT tail with the same branching as before:
	order needs both orderBy and orderMode, limit needs both startAt and endAt,
	and order is ignored when only one of startAt/endAt is present.
	Returns the sql tail (possibly empty) or null when something is invalid.
	=============================================*/

	static private function filled($value){

		return $value !== null && $value !== "";

	}

	static private function tail($tables, $orderBy, $orderMode, $startAt, $endAt){

		$hasOrder = self::filled($orderBy) && self::filled($orderMode);
		$noOrder = !self::filled($orderBy) && !self::filled($orderMode);
		$hasLimit = self::filled($startAt) && self::filled($endAt);
		$noLimit = !self::filled($startAt) && !self::filled($endAt);

		$sql = "";

		if($hasOrder && ($noLimit || $hasLimit)){

			$mode = strtoupper(trim((string)$orderMode));

			if($mode !== "ASC" && $mode !== "DESC"){ return null; }

			$by = self::validColumns((string)$orderBy, $tables);

			if($by === null){ return null; }

			$sql .= " ORDER BY ".$by." ".$mode;

		}

		if($hasLimit && ($hasOrder || $noOrder)){

			$sql .= " LIMIT ".max(0, (int)$startAt).", ".max(0, (int)$endAt);

		}

		return $sql;

	}

	/*=============================================
	Run a prepared statement; false on database errors (null is reserved
	for identifiers rejected by validation, [] for an empty result)
	=============================================*/

	static private function run($sql, $params){

		try{

			$stmt = Connection::connect()->prepare($sql);

			if(self::$beforeExecute !== null){

				call_user_func(self::$beforeExecute, $sql, $params);

			}

			$stmt -> execute($params);

		}catch(PDOException $Exception){

			// Distinct from an empty result: callers must not read it as "not found".
			// The detail goes to the log only, never to the response.
			error_log("GetModel query failed: ".$Exception->getMessage());

			return false;

		}

		return $stmt -> fetchAll(PDO::FETCH_CLASS);

	}

	/*=============================================
	Summary of a query instead of its rows: MySQL counts and adds, so the answer
	does not grow with the business. $spec, as it comes in the request (null = off):
	  sum=<column>   groupBy=<column>   period=month   top=<n groups with the most>
	Rows: total (how many), suma (0 without rows) and grupo, when they apply
	=============================================*/

	static private $summary = null;

	static public function useSummary($spec){

		self::$summary = $spec;

	}

	static private function oneColumn($name, $tables){

		return is_string($name) && strpos($name, ",") === false ? self::validColumns($name, $tables) : null;

	}

	static private function summarize($tables, $from, $where, $params){

		$sum = self::$summary["sum"] ?? "";
		$group = self::$summary["groupBy"] ?? "";
		$period = self::$summary["period"] ?? "";
		$top = self::$summary["top"] ?? "";
		$sql = "SELECT COUNT(*) AS total";

		if($sum !== ""){

			$column = self::oneColumn($sum, $tables);

			if($column === null){ return null; }

			$sql .= ", COALESCE(SUM(".$column."), 0) AS suma";

		}

		if($group === ""){ return self::run($sql." FROM ".$from.$where, $params); }

		$column = self::oneColumn($group, $tables);

		if($column === null || !in_array($period, array("", "month"), true)){ return null; }

		if($period === "month"){ $column = "DATE_FORMAT(".$column.", '%Y-%m')"; }

		$sql .= ", ".$column." AS grupo FROM ".$from.$where." GROUP BY grupo ORDER BY ";
		$sql .= $top === "" ? "grupo" : ($sum === "" ? "total" : "suma")." DESC, grupo LIMIT ".max(1, (int)$top);

		return self::run($sql, $params);

	}

	/*=============================================
	Shared builder for every query shape
	$mode: "none", "equal" (col = value), "search" (first col LIKE, rest =), "range"
	The first column of a search may be several: "name|surname|dni" looks in all of
	them at once, as a single text. Its value may be several texts separated by \x1F:
	the row needs any of them. \x1E is a comma
	=============================================*/

	static private function build($tables, $from, $select, $orderBy, $orderMode, $startAt, $endAt, $linkTo = null, $values = null, $mode = "none", $between1 = null, $between2 = null, $filterTo = null, $inTo = null){

		$select = self::validColumns($select, $tables, true);

		if($select === null){ return null; }

		$where = "";
		$params = array();

		if($mode === "equal" || $mode === "search"){

			$linkToArray = explode(",", (string)$linkTo);

			if(self::validColumns($mode === "search" ? str_replace("|", ",", (string)$linkTo) : (string)$linkTo, $tables) === null){ return null; }

			$valuesArray = explode(",", (string)$values);
			$conditions = array();

			foreach ($linkToArray as $key => $column) {

				if($mode === "search" && $key === 0){

					$text = strpos($column, "|") === false ? $column : "CONCAT_WS(' ', ".str_replace("|", ", ", $column).")";
					$any = array();

					foreach (explode("\x1F", $valuesArray[0]) as $n => $value) {

						$any[] = $text." LIKE CONCAT('%', :s".$n.", '%')";
						$params[":s".$n] = str_replace("\x1E", ",", $value);

					}

					$conditions[] = "(".implode(" OR ", $any).")";

				}else{

					$conditions[] = $column." = :v".$key;
					$params[":v".$key] = $valuesArray[$key] ?? null;

				}

			}

			$where = " WHERE ".implode(" AND ", $conditions);

		}else if($mode === "range"){

			$linkToSafe = self::validColumns((string)$linkTo, $tables);

			if($linkToSafe === null){ return null; }

			$where = " WHERE ".$linkToSafe." BETWEEN :between1 AND :between2";
			$params[":between1"] = (string)$between1;
			$params[":between2"] = (string)$between2;

			if($filterTo != null && $inTo != null){

				$filterSafe = self::validColumns((string)$filterTo, $tables);

				if($filterSafe === null){ return null; }

				$marks = array();

				foreach (explode(",", (string)$inTo) as $key => $item) {

					$marks[] = ":in".$key;
					$params[":in".$key] = trim($item, " '\"");

				}

				$where .= " AND ".$filterSafe." IN (".implode(",", $marks).")";

			}

		}

		if(self::$summary !== null){ return self::summarize($tables, $from, $where, $params); }

		$tail = self::tail($tables, $orderBy, $orderMode, $startAt, $endAt);

		if($tail === null){ return null; }

		return self::run("SELECT ".$select." FROM ".$from.$where.$tail, $params);

	}

	/*=============================================
	Single table helpers
	=============================================*/

	static private function single($table, $select, $orderBy, $orderMode, $startAt, $endAt, $linkTo = null, $values = null, $mode = "none", $between1 = null, $between2 = null, $filterTo = null, $inTo = null){

		$columns = self::visibleColumns($table);

		if($columns === null){ return null; }

		return self::build(array($table => $columns), $table, $select, $orderBy, $orderMode, $startAt, $endAt, $linkTo, $values, $mode, $between1, $between2, $filterTo, $inTo);

	}

	static private function related($rel, $type, $select, $orderBy, $orderMode, $startAt, $endAt, $linkTo = null, $values = null, $mode = "none", $between1 = null, $between2 = null, $filterTo = null, $inTo = null){

		$relation = self::relationFrom($rel, $type);

		if($relation === null){ return null; }

		return self::build($relation[0], $relation[1], $select, $orderBy, $orderMode, $startAt, $endAt, $linkTo, $values, $mode, $between1, $between2, $filterTo, $inTo);

	}

	/*=============================================
	Peticiones GET sin filtro
	=============================================*/

	static public function getData($table, $select,$orderBy,$orderMode,$startAt,$endAt){

		return self::single($table, $select, $orderBy, $orderMode, $startAt, $endAt);

	}

	/*=============================================
	Peticiones GET con filtro
	=============================================*/
	
	static public function getDataFilter($table, $select, $linkTo, $equalTo, $orderBy,$orderMode,$startAt,$endAt){

		return self::single($table, $select, $orderBy, $orderMode, $startAt, $endAt, $linkTo, $equalTo, "equal");

	}

	/*=============================================
	Peticiones GET sin filtro entre tablas relacionadas
	=============================================*/

	static public function getRelData($rel, $type, $select, $orderBy,$orderMode,$startAt,$endAt){

		return self::related($rel, $type, $select, $orderBy, $orderMode, $startAt, $endAt);
		
	}

	/*=============================================
	Peticiones GET con filtro entre tablas relacionadas
	=============================================*/

	static public function getRelDataFilter($rel, $type, $select, $linkTo, $equalTo, $orderBy,$orderMode,$startAt,$endAt){

		return self::related($rel, $type, $select, $orderBy, $orderMode, $startAt, $endAt, $linkTo, $equalTo, "equal");
		
	}

	/*=============================================
	Peticiones GET para el buscador sin relaciones
	=============================================*/

	static public function getDataSearch($table, $select, $linkTo, $search,$orderBy,$orderMode,$startAt,$endAt){

		return self::single($table, $select, $orderBy, $orderMode, $startAt, $endAt, $linkTo, $search, "search");

	}

	/*=============================================
	Peticiones GET para el buscador entre tablas relacionadas
	=============================================*/

	static public function getRelDataSearch($rel, $type, $select, $linkTo, $search, $orderBy,$orderMode,$startAt,$endAt){

		return self::related($rel, $type, $select, $orderBy, $orderMode, $startAt, $endAt, $linkTo, $search, "search");
		
	}

	/*=============================================
	Peticiones GET para selección de rangos
	=============================================*/

	static public function getDataRange($table,$select,$linkTo,$between1,$between2,$orderBy,$orderMode,$startAt,$endAt, $filterTo, $inTo){

		return self::single($table, $select, $orderBy, $orderMode, $startAt, $endAt, $linkTo, null, "range", $between1, $between2, $filterTo, $inTo);

	}

	/*=============================================
	Peticiones GET para selección de rangos con relaciones
	=============================================*/

	static public function getRelDataRange($rel,$type,$select,$linkTo,$between1,$between2,$orderBy,$orderMode,$startAt,$endAt, $filterTo, $inTo){

		return self::related($rel, $type, $select, $orderBy, $orderMode, $startAt, $endAt, $linkTo, null, "range", $between1, $between2, $filterTo, $inTo);

	}


	/*=============================================
	Narrow, explicit secret lookups. These are the only routes that hand a
	secret to an HTTP caller: each returns one column for one subject and
	requires a live session token, not just the shared API key. A failed
	query returns false (500); no match or no valid token returns null (404).
	=============================================*/

	// Active admin with one of $roles for a live token: false = failed query, null = not allowed
	static private function adminByToken($token, $select, $roles){

		if(!is_string($token) || $token === ""){ return null; }

		$rows = self::getDataFilter("admins", "token_exp_admin,status_admin,rol_admin,".$select, "token_admin", $token, null, null, null, null);

		if($rows === false){ return false; }

		if(empty($rows) || time() >= (int)$rows[0]->token_exp_admin){ return null; }

		return ((int)$rows[0]->status_admin === 1 && in_array($rows[0]->rol_admin, $roles, true)) ? $rows[0] : null;

	}

	// ChatGPT credentials of the admin that owns a valid (unexpired) token
	static public function chatgptByToken($token){

		return self::trusted(function() use ($token){

			$admin = self::adminByToken($token, "id_admin,chatgpt_admin", self::BUILDER_ROLES);

			return is_object($admin) ? array((object)array("id_admin" => (int)$admin->id_admin, "chatgpt_admin" => $admin->chatgpt_admin)) : $admin;

		});

	}

	// Issuer row (.p12 file and encrypted password included) of the office that issues the
	// document. Whole row: the .p12 column does not have the same name in every installation
	static public function certificateByOffice($ruc, $office, $token){

		if(!is_string($ruc) || !preg_match('/^[0-9]{10,13}$/D', $ruc)){ return null; }

		if(!is_scalar($office) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string)$office)){ return null; }

		return self::trusted(function() use ($ruc, $office, $token){

			$admin = self::adminByToken($token, "id_office_admin", self::INVOICING_ROLES);

			if(!is_object($admin)){ return $admin; }

			// Office 0 is a general admin; anyone else only signs for their own office
			if($admin->id_office_admin === null || !in_array((int)$admin->id_office_admin, array(0, (int)$office), true)){ return null; }

			$rows = self::getDataFilter("informations", "*", "ruc_information,id_office_information", $ruc.",".$office, null, null, null, null);

			return $rows === false ? false : (empty($rows) ? null : $rows);

		});

	}

	// SMTP account that an office uses (office=N) or one account (account=N). The
	// background workers that send the emails have no session, so this route takes no
	// token: it only hands out the ciphertext, useless without the CMS app_key, and
	// refuses a row whose password is not encrypted.
	static public function mailAccount($query){

		$number = fn ($value, $pattern) => is_string($value) && preg_match($pattern, $value);
		$account = $number($query["account"] ?? null, '/^[1-9][0-9]{0,9}$/D');

		if(!$account && !$number($query["office"] ?? null, '/^[0-9]{1,10}$/D')){ return null; }

		return self::trusted(function() use ($query, $account){

			$rows = $account
				? self::getDataFilter("mail_settings", "*", "id_mail_setting", $query["account"], null, null, null, null)
				: self::getData("mail_settings", "*", "id_mail_setting", "ASC", null, null);

			if($rows === false){ return false; }

			$row = $account ? ($rows[0] ?? null) : self::mailAccountOf($rows ?: array(), (int)$query["office"]);

			if($row === null){ return null; }

			return strpos((string)$row->password_mail_setting, "enc:v1:") === 0 ? array($row) : false;

		});

	}

	// The extra account that lists the office, otherwise the main one
	static public function mailAccountOf($rows, $office){

		$main = null;

		foreach($rows as $row){

			if(!empty($row->main_mail_setting)){

				$main = $row;

			}else if(in_array((string)$office, explode(",", (string)$row->offices_mail_setting), true)){

				return $row;
			}
		}

		return $main;

	}

}
