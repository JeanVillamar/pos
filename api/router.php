<?php

/*=============================================
Router for the PHP built-in server (php -S 0.0.0.0:8001 router.php).
The API serves no static files: every request goes to index.php, so
logs, config, models and vendor/ are never downloadable.
=============================================*/

$_SERVER["SCRIPT_NAME"] = "/index.php";
$_SERVER["SCRIPT_FILENAME"] = __DIR__ . "/index.php";

require __DIR__ . "/index.php";
