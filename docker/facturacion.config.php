<?php

/*=============================================
cms/config/facturacion.config.php of the Docker image. The image is the same for
every client: their data comes from the environment (cliente.env) and the CMS.
  - app_key  POS_APP_KEY, read by SecretController
  - smtp     page Correo of the CMS; there is no account of the system
=============================================*/

$config = require __DIR__ . "/facturacion.config.example.php";

unset($config["app_key"], $config["smtp"]);

// Invoices are only real when production is asked for explicitly
$config["ambiente"] = getenv("POS_SRI_AMBIENTE") === "2" ? "2" : "1";
$config["php_cli"] = "/usr/local/bin/php";

return $config;
