<?php

/*=============================================
Worker de facturación electrónica (se ejecuta en segundo plano)

Recibe un XML ya firmado y hace la parte lenta del flujo
sin bloquear la venta en el POS:

  1. Envía el comprobante a Recepción del SRI
  2. Consulta la Autorización (con reintentos)
  3. Guarda el XML autorizado
  4. Genera el PDF (RIDE)
  5. Envía el comprobante por correo al cliente
  6. Actualiza el estado en la tabla invoices (vía API)

Los pasos viven en factura_lib.php (compartidos con el reprocesador
reprocesar_facturas.php, que reintenta las facturas atascadas).

Uso:
  php procesar_factura.php --firmado=/ruta/firmado.xml --clave=CLAVE_ACCESO [--email-cliente=x@y.com] [--email-emisor=x@y.com]
=============================================*/

if (php_sapi_name() !== "cli") {
	die("Este script solo puede ejecutarse por línea de comandos.");
}

date_default_timezone_set("America/Guayaquil");

require_once __DIR__ . "/factura_lib.php";

$opciones = getopt("", array("firmado:", "clave:", "email-cliente::", "email-emisor::"));

$rutaFirmado  = $opciones["firmado"] ?? null;
$claveAcceso  = $opciones["clave"] ?? null;
$emailCliente = $opciones["email-cliente"] ?? null;
$emailEmisor  = $opciones["email-emisor"] ?? null;

if (!$rutaFirmado || !$claveAcceso) {
	fwrite(STDERR, "Faltan parámetros --firmado y/o --clave\n");
	exit(1);
}

exit(facturaProcesar($rutaFirmado, $claveAcceso, $emailCliente, $emailEmisor, "resend"));
