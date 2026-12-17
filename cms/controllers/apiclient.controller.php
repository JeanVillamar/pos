<?php

require_once __DIR__ . '/curl.controller.php';

/*=============================================
Envoltorio delgado sobre CurlController::request() que elimina el
boilerplate repetido en cada llamada (declarar $method/$fields,
codificar el body en PUT). No cambia el contrato de retorno: sigue
devolviendo el mismo stdClass con ->status/->results que ya devuelve
CurlController::request(), así que es un reemplazo directo.
=============================================*/
class ApiClient
{
    public static function get($url)
    {
        return CurlController::request($url, "GET", []);
    }

    /*=============================================
    How many rows $url gives, counted by MySQL. Zero when it fails
    =============================================*/
    public static function total($url): int
    {
        $response = self::summary($url);

        return (int)($response->results[0]->total ?? 0);
    }

    /*=============================================
    Counts and sums of $url made by MySQL: $spec is sum, groupBy, period, top
    (GetModel::useSummary of the API)
    =============================================*/
    public static function summary($url, array $spec = [])
    {
        return self::get($url . (strpos($url, "?") === false ? "?" : "&") . http_build_query(["summary" => 1] + $spec));
    }

    public static function post($url, $fields = [])
    {
        return CurlController::request($url, "POST", $fields);
    }

    public static function put($url, $fields = [])
    {
        return CurlController::request($url, "PUT", http_build_query($fields));
    }

    public static function delete($url)
    {
        return CurlController::request($url, "DELETE", []);
    }
}
