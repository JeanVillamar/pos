<?php

/*=============================================
Columns the API never returns through its generic GET endpoints
(api/models/sensitivecolumns.php; a unit test keeps both lists equal).
The generic dynamic forms must neither render nor write them: they no
longer arrive in the record, so posting the empty field back would wipe a
session token or recovery code.
=============================================*/
class SecretColumns{

	const ALL = array(

		"password_admin", "token_admin", "token_exp_admin", "scode_admin", "chatgpt_admin",
		"password_certification_information",
		"keys_folder",
		"password_mail_setting"

	);

	// Written only through their own branch of DynamicController (hashed / encrypted, kept when blank)
	const WRITE_ONLY = array("password_admin", "password_certification_information");

	/* True for secret columns the generic form must skip entirely. */
	static public function skipInGenericForm($column){

		// MySQL ignores the case of column names; the write-only branches match the exact name
		return in_array(strtolower(trim((string)$column)), self::ALL, true) && !in_array($column, self::WRITE_ONLY, true);

	}

	/* ChatGPT credentials {token, org} from the narrow API route, only if they belong to $idAdmin. */
	static public function chatgptKey($response, $idAdmin){

		$row = is_object($response) && ($response->status ?? null) == 200 ? ($response->results[0] ?? null) : null;

		if(!is_object($row) || (int)($row->id_admin ?? 0) !== (int)$idAdmin){ return null; }

		$key = json_decode((string)($row->chatgpt_admin ?? ""));

		return is_object($key) && !empty($key->token) ? $key : null;

	}

	/* Columns of a module the generic form handles. */
	static public function formColumns($columns){

		return array_values(array_filter($columns, function($column){

			return !self::skipInGenericForm($column->title_column);

		}));

	}

}
