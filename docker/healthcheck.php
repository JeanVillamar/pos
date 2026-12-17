<?php

/* Healthy = the CMS reaches the API, and the API the database of the client */

require "/var/www/pos/cms/controllers/curl.controller.php";

$pages = CurlController::request("pages?select=id_page", "GET", array());
$cms = @file_get_contents("http://127.0.0.1:8080/views/assets/img/favicon.svg");

exit(is_object($pages) && (int)($pages->status ?? 0) === 200 && $cms !== false ? 0 : 1);
