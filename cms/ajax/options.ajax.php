<?php

require_once "../controllers/ajaxguard.controller.php";

/*=============================================
Options of a select while the user types (SelectOptions). GET: it only reads.
  ?clients=1&term=...            clients of the sale
  ?column=<id_column>&term=...   table related to that column of a module
=============================================*/

isset($_GET["clients"]) ? AjaxGuard::enforce(AjaxGuard::page("pos")) : AjaxGuard::enforce(AjaxGuard::ANY);

require_once "../controllers/curl.controller.php";
require_once "../controllers/selectoptions.controller.php";

$term = is_string($_GET["term"] ?? null) ? $_GET["term"] : "";

header("Content-Type: application/json; charset=utf-8");

if (isset($_GET["clients"])) {

	echo SelectOptions::json(SelectOptions::clients($term));
	return;
}

// The table comes from the saved column, never from the request, and needs
// the same permission as the page of its module
$column = ApiClient::get("columns?linkTo=id_column&equalTo=" . ApiUrl::int($_GET["column"] ?? 0) . "&select=id_module_column,title_column,type_column,matrix_column");

if ((int)$column->status !== 200 || $column->results[0]->type_column !== "relations") {

	AjaxGuard::deny(403);
}

$column = $column->results[0];
$module = ApiClient::get("modules?linkTo=id_module&equalTo=" . (int)$column->id_module_column . "&select=title_module");

AjaxGuard::enforceTable((int)$module->status === 200 ? $module->results[0]->title_module : "");

echo SelectOptions::json(SelectOptions::relation($column, $_SESSION["admin"], $term));
