<?php

/*=============================================
Email of an authorized credit note to the customer. The invoice mailer
(mail.php) reads <factura> XML, so credit notes have their own short message.
=============================================*/

require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/../controllers/creditnotepdf.controller.php';
require_once __DIR__ . '/../controllers/escape.helper.php';

function enviarcorreoNotaCredito(string $rutaPDF, string $rutaXML, string $mailClient, string $mailTransmitter, ?array $smtpPropio = null, int $idSucursal = 0, string $sucursal = ''): void
{
    $config = require __DIR__ . '/../config/facturacion.config.php';
    $smtpConfig = $smtpPropio ?? $config['smtp'] ?? null;

    if (!$smtpConfig) {
        throw new Exception("No existe configuración SMTP en cms/config/facturacion.config.php.");
    }

    $parser = new CreditNoteXmlParser($rutaXML);
    $nc = $parser->datos;
    $emisor = obtenerInformationCorreo($nc['ruc'] ?? '', $idSucursal);
    $marca = primerValorCorreo($emisor, ['name_comercial_information', 'name_information']) ?: ($nc['razonSocial'] ?: 'Emisor');
    $emailEmisor = primerValorCorreo($emisor, ['email_information']) ?: $mailTransmitter;

    $remitente = MailSettings::senderName($marca, $sucursal);
    $asunto = "Nota de crédito electrónica " . $nc['numero'] . " - " . $remitente;
    $html = '<div style="font-family:Arial,Helvetica,sans-serif;color:#1f2933;max-width:560px;margin:0 auto">'
        . '<h2 style="margin-bottom:4px">' . pos_html($marca) . '</h2>'
        . '<p>Estimado/a ' . pos_html($nc['razonSocialComprador'] ?: 'cliente') . ',</p>'
        . '<p>Adjuntamos su nota de crédito electrónica <strong>' . pos_html($nc['numero']) . '</strong>, '
        . 'que modifica la factura <strong>' . pos_html($nc['numDocModificado']) . '</strong>.</p>'
        . '<p>Motivo: ' . pos_html($nc['motivo']) . '<br>Valor: <strong>$ ' . number_format($nc['valorModificacion'], 2, '.', ',') . '</strong></p>'
        . '<p style="font-size:12px;color:#667">Clave de acceso: ' . pos_html($parser->claveAcceso) . '</p></div>';
    $alt = "Nota de crédito " . $nc['numero'] . " (modifica la factura " . $nc['numDocModificado'] . "). Motivo: " . $nc['motivo']
        . ". Valor: $ " . number_format($nc['valorModificacion'], 2, '.', ',');

    $mailer = new FacturaMailer($smtpConfig);
    $mailer->setSenderName($remitente);

    if (filter_var($emailEmisor, FILTER_VALIDATE_EMAIL)) {
        $mailer->addReplyTo($emailEmisor, $remitente);
    }

    if (
        $mailer->addRecipient($mailClient, $nc['razonSocialComprador'] ?: 'cliente')
            ->attachDocument($rutaPDF, $rutaXML, 'nota-credito', $nc['numero'])
            ->setBody($asunto, $html, $alt)
            ->send()
    ) {
        echo "Nota de crédito enviada a {$mailClient}\n";
    } else {
        throw new RuntimeException($mailer->error());
    }
}
