<?php

/*=============================================
Configuración de Facturación Electrónica (SRI Ecuador)

Copiar este archivo como facturacion.config.php y completar
los valores reales. facturacion.config.php NO se sube a git.
=============================================*/

return [

	// Clave privada de la aplicación para cifrar secretos reversibles.
	// Generar una distinta por entorno y NO cambiarla luego de guardar secretos.
	"app_key" => "CAMBIAR_POR_UN_VALOR_ALEATORIO_LARGO",

	// 1 = pruebas (celcer), 2 = producción (cel)
	"ambiente" => "1",

	// Endpoints SOAP del SRI por ambiente
	"sri" => [
		"1" => [
			"recepcion"    => "https://celcer.sri.gob.ec/comprobantes-electronicos-ws/RecepcionComprobantesOffline?wsdl",
			"autorizacion" => "https://celcer.sri.gob.ec/comprobantes-electronicos-ws/AutorizacionComprobantesOffline?wsdl"
		],
		"2" => [
			"recepcion"    => "https://cel.sri.gob.ec/comprobantes-electronicos-ws/RecepcionComprobantesOffline?wsdl",
			"autorizacion" => "https://cel.sri.gob.ec/comprobantes-electronicos-ws/AutorizacionComprobantesOffline?wsdl"
		]
	],

	// Binario PHP CLI que lanza los workers en segundo plano. Obligatorio bajo
	// PHP-FPM/CGI (PHP_BINARY sería php-fpm); si se omite se usa el binario actual
	// cuando es CLI, o PHP_BINDIR/php, o "php" del PATH.
	// "php_cli" => "/opt/homebrew/opt/php@8.1/bin/php",

	// Reintentos al consultar la autorización (el SRI tarda unos segundos en procesar)
	"autorizacion" => [
		"reintentos"      => 5,
		"espera_segundos" => 2
	],

	// Cola de reintentos de facturas atascadas (cms/workers/reprocesar_facturas.php).
	// Todas las claves son opcionales: si se omiten valen lo indicado aquí.
	"reintentos_factura" => [
		// Espera tras el 1er, 2do, ... intento (segundos); el último valor se repite
		"backoff_segundos" => [60, 120, 300, 600, 1800, 3600],
		// Deja de reintentar sola a estas horas de crear la factura (el reenvío manual sigue disponible)
		"horas_max"        => 24,
		// Una factura sin autorizar tras estos minutos dispara la alerta en Facturación
		"alerta_minutos"   => 10
	],

	// Ruta al binario de java. null = detección automática
	// macOS (Homebrew): /opt/homebrew/opt/openjdk/bin/java
	// Windows: C:\\Program Files\\Java\\jdk-24.0.1\\bin\\java.exe
	"java_bin" => null,

	// Certificado .p12, clave, datos del emisor y logo:
	// se configuran en la tabla informations desde el CMS.

	// Cuenta SMTP general para enviar el comprobante al cliente. Cada sucursal
	// puede usar la suya desde la página Correo del CMS.
	"smtp" => [
		"host"     => "smtp.gmail.com",
		"user"     => "CAMBIAR@gmail.com",
		"pass"     => "CAMBIAR (app password)",
		"port"     => 587,
		"secure"   => "tls",
		"from"     => "CAMBIAR@gmail.com",
		"fromName" => "smartposline"
	]

];
