<?php

require_once __DIR__ . '/apiclient.controller.php';

/*=============================================
Options of the selects that can have thousands of rows: the page only carries the
first ones and the rest are searched while typing (ajax/options.ajax.php).
=============================================*/
class SelectOptions
{
	const LIMIT = 20;

	/*=============================================
	Clients: [id => "name surname dni"]. An empty term gives the first ones, and
	the first client is the final consumer
	=============================================*/
	public static function clients(string $term = ""): array
	{
		$url = "clients?select=id_client,name_client,surname_client,dni_client&orderBy=id_client&orderMode=ASC&startAt=0&endAt=" . self::LIMIT;

		if (trim($term) !== "") {
			$url .= "&linkTo=name_client|surname_client|dni_client&search=" . ApiUrl::term($term);
		}

		return self::clientLabels(ApiClient::get($url));
	}

	public static function client($idClient): array
	{
		return self::clientLabels(ApiClient::get("clients?select=id_client,name_client,surname_client,dni_client&linkTo=id_client&equalTo=" . ApiUrl::int($idClient)));
	}

	private static function clientLabels($response): array
	{
		$options = array();

		foreach (self::rows($response) as $client) {
			$options[$client->id_client] = urldecode((string)$client->name_client) . " " . urldecode((string)$client->surname_client) . " " . urldecode((string)$client->dni_client);
		}

		return $options;
	}

	/*=============================================
	Rows of the table a "relations" column points to: [id => "id - second column"]
	=============================================*/
	public static function relation($column, $admin, string $term = "", $selected = null): array
	{
		$table = ApiUrl::name($column->matrix_column ?? "");

		if ($table === "") {
			return array();
		}

		$filter = self::filter($column, $admin);
		$where = $filter === "" ? "" : "&linkTo=" . $filter[0] . "&equalTo=" . $filter[1];
		$page = "&startAt=0&endAt=" . self::LIMIT;
		$first = self::rows(ApiClient::get($table . "?select=*" . $where . $page));

		if (empty($first)) {
			return array();
		}

		list($id, $label) = array_keys((array)$first[0]);
		$options = self::relationLabels($first, $id, $label);

		if (trim($term) !== "") {
			$search = $id . "|" . $label . ($filter === "" ? "" : "," . $filter[0]);
			$value = ApiUrl::term($term) . ($filter === "" ? "" : "," . $filter[1]);

			return self::relationLabels(self::rows(ApiClient::get($table . "?select=" . $id . "," . $label . "&linkTo=" . $search . "&search=" . $value . $page)), $id, $label);
		}

		// The one already saved may be beyond the first page
		if (!empty($selected) && !isset($options[$selected])) {
			$link = $id . ($filter === "" ? "" : "," . $filter[0]);
			$value = ApiUrl::value($selected) . ($filter === "" ? "" : "," . $filter[1]);
			$options += self::relationLabels(self::rows(ApiClient::get($table . "?select=" . $id . "," . $label . "&linkTo=" . $link . "&equalTo=" . $value)), $id, $label);
		}

		return $options;
	}

	/*=============================================
	Page and text of the row a "relations" cell points to: [url_page, second column].
	The rows of a list repeat them, so each one is read once per request
	=============================================*/
	public static function linked($table, $id): array
	{
		static $modules = array();
		static $texts = array();

		$table = ApiUrl::name($table);
		$id = ApiUrl::int($id);

		if (!isset($modules[$table])) {
			$rows = self::rows(ApiClient::get("relations?rel=modules,pages&type=module,page&linkTo=type_module,title_module&equalTo=tables," . $table . "&select=url_page,suffix_module"));
			$modules[$table] = $rows[0] ?? (object)array("url_page" => "", "suffix_module" => "");
		}

		if (!isset($texts[$table][$id])) {
			$rows = self::rows(ApiClient::get($table . "?linkTo=id_" . ApiUrl::name($modules[$table]->suffix_module) . "&equalTo=" . $id));
			$texts[$table][$id] = urldecode((string)(array_values((array)($rows[0] ?? array()))[1] ?? ""));
		}

		return array($modules[$table]->url_page, $texts[$table][$id]);
	}

	/*=============================================
	[column, value] that limits the rows to the office of the user; "" for the
	superadmin and the general admin, who see every office
	=============================================*/
	public static function filter($column, $admin)
	{
		if ($admin->rol_admin == "superadmin" || ($admin->rol_admin == "admin" && !isset($admin->phone_office))) {
			return "";
		}

		$table = (string)$column->matrix_column;
		$name = $table !== "offices"
			? "id_office_" . (explode("_", (string)$column->title_column)[1] ?? "")
			: "id_office";

		return array(ApiUrl::name($name), ApiUrl::int($admin->id_office_admin));
	}

	private static function rows($response): array
	{
		return (int)($response->status ?? 0) === 200 && is_array($response->results) ? $response->results : array();
	}

	private static function relationLabels(array $rows, string $id, string $label): array
	{
		$options = array();

		foreach ($rows as $row) {
			$options[$row->{$id}] = $row->{$id} . " - " . urldecode((string)$row->{$label});
		}

		return $options;
	}

	/*=============================================
	Answer for select2
	=============================================*/
	public static function json(array $options): string
	{
		$results = array();

		foreach ($options as $id => $text) {
			$results[] = array("id" => $id, "text" => $text);
		}

		return json_encode(array("results" => $results), JSON_INVALID_UTF8_SUBSTITUTE);
	}
}
