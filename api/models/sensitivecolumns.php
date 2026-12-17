<?php

/*=============================================
Columns that the generic GET endpoints must never return, filter by or
sort by. A filter on a secret column is an oracle (equalTo=<guess> answers
"does this token / code / hash exist"), so the columns are removed from the
set GetModel validates requests against, not only from the response.

Internal callers that really need them (token validation, login) opt in
through GetModel::trusted(). Keep cms/controllers/secretcolumns.helper.php
in sync (a unit test compares both lists).
=============================================*/
class SensitiveColumns{

	const MAP = array(

		"admins" => array("password_admin", "token_admin", "token_exp_admin", "scode_admin", "chatgpt_admin"),
		"informations" => array("password_certification_information"),
		"folders" => array("keys_folder"),
		"mail_settings" => array("password_mail_setting")

	);

	static public function forTable($table){

		// Some MySQL setups match table names case-insensitively
		return self::MAP[strtolower((string)$table)] ?? array();

	}

}
