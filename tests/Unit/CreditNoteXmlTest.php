<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/creditnote.controller.php';
require_once __DIR__ . '/../../cms/controllers/creditnotexml.controller.php';

/*=============================================
SRI notaCredito v1.1.0 document. The official XSD is not in the repository
(only factura_V1.1.0.xsd), so the element names and ORDER asserted here follow
the SRI "ficha técnica" structure; they are the contract the SRI test
environment accepted when this was implemented.
=============================================*/
final class CreditNoteXmlTest extends TestCase
{
    private function data(array $override = []): array
    {
        $invoice = [
            10 => ['id_sale' => 10, 'id_product' => 1, 'qty' => 2, 'subtotal' => 240.00, 'discount' => 0.0, 'tax_product' => 'IVA_15'],
            11 => ['id_sale' => 11, 'id_product' => 2, 'qty' => 3, 'subtotal' => 10.00, 'discount' => 0.0, 'tax_product' => 'IVA_0'],
        ];
        $plan = CreditNote::plan($invoice, [], [10 => 1, 11 => 3]);

        return $override + [
            'ambiente' => '1',
            'ruc' => '0951656735001',
            'razonSocial' => 'EMISOR & HIJOS S.A.',
            'nombreComercial' => 'Negocio TEST',
            'dirMatriz' => 'Av. Principal 123',
            'dirEstablecimiento' => 'Calle 2',
            'obligadoContabilidad' => 'NO',
            'estab' => '001',
            'ptoEmi' => '001',
            'secuencial' => '000000007',
            'claveAcceso' => str_repeat('1', 49),
            'fechaEmision' => '15/12/2026',
            'comprador' => ['tipoIdentificacion' => '05', 'razonSocial' => 'Juan Pérez', 'identificacion' => '0912345678'],
            'numDocModificado' => '001-001-000000123',
            'fechaEmisionDocSustento' => '14/12/2026',
            'motivo' => 'Devolución de producto',
            'plan' => $plan,
            'productos' => [10 => ['sku' => 'SKU-10', 'title' => 'Hielo & Cía'], 11 => ['sku' => 'SKU-11', 'title' => 'Fundas']],
            'emailCliente' => 'cliente@example.com',
            'emailEmisor' => 'emisor@example.com',
            'telefonoEmisor' => '0999999999',
        ];
    }

    private function load(string $xml): DOMDocument
    {
        $doc = new DOMDocument();
        $this->assertTrue($doc->loadXML($xml), 'well-formed XML');
        return $doc;
    }

    private function childNames(DOMElement $el): array
    {
        $names = [];
        foreach ($el->childNodes as $n) {
            if ($n instanceof DOMElement) {
                $names[] = $n->nodeName;
            }
        }
        return $names;
    }

    private function text(DOMDocument $doc, string $path): string
    {
        $xp = new DOMXPath($doc);
        $n = $xp->query($path);
        $this->assertSame(1, $n->length, $path);
        return $n->item(0)->textContent;
    }

    public function testRootAndInfoTributariaOfACreditNote(): void
    {
        $doc = $this->load(CreditNoteXml::build($this->data()));
        $root = $doc->documentElement;

        $this->assertSame('notaCredito', $root->nodeName);
        $this->assertSame('comprobante', $root->getAttribute('id'));
        $this->assertSame('1.1.0', $root->getAttribute('version'));
        $this->assertSame(['infoTributaria', 'infoNotaCredito', 'detalles', 'infoAdicional'], $this->childNames($root));

        $this->assertSame(
            ['ambiente', 'tipoEmision', 'razonSocial', 'nombreComercial', 'ruc', 'claveAcceso', 'codDoc', 'estab', 'ptoEmi', 'secuencial', 'dirMatriz'],
            $this->childNames($doc->getElementsByTagName('infoTributaria')->item(0))
        );
        $this->assertSame('04', $this->text($doc, '//infoTributaria/codDoc'));
        $this->assertSame('000000007', $this->text($doc, '//infoTributaria/secuencial'));
        $this->assertSame('EMISOR & HIJOS S.A.', $this->text($doc, '//infoTributaria/razonSocial'));
    }

    public function testInfoNotaCreditoFieldOrderAndValues(): void
    {
        $doc = $this->load(CreditNoteXml::build($this->data()));

        $this->assertSame(
            [
                'fechaEmision', 'dirEstablecimiento', 'tipoIdentificacionComprador', 'razonSocialComprador',
                'identificacionComprador', 'obligadoContabilidad', 'codDocModificado', 'numDocModificado',
                'fechaEmisionDocSustento', 'totalSinImpuestos', 'valorModificacion', 'moneda', 'totalConImpuestos', 'motivo',
            ],
            $this->childNames($doc->getElementsByTagName('infoNotaCredito')->item(0))
        );

        $this->assertSame('15/12/2026', $this->text($doc, '//infoNotaCredito/fechaEmision'));
        $this->assertSame('01', $this->text($doc, '//infoNotaCredito/codDocModificado'));
        $this->assertSame('001-001-000000123', $this->text($doc, '//infoNotaCredito/numDocModificado'));
        $this->assertSame('14/12/2026', $this->text($doc, '//infoNotaCredito/fechaEmisionDocSustento'));
        $this->assertSame('130.00', $this->text($doc, '//infoNotaCredito/totalSinImpuestos'));
        $this->assertSame('148.00', $this->text($doc, '//infoNotaCredito/valorModificacion'));
        $this->assertSame('DOLAR', $this->text($doc, '//infoNotaCredito/moneda'));
        $this->assertSame('Devolución de producto', $this->text($doc, '//infoNotaCredito/motivo'));
    }

    public function testTotalConImpuestosHasOneEntryPerIvaRate(): void
    {
        $doc = $this->load(CreditNoteXml::build($this->data()));
        $xp = new DOMXPath($doc);
        $groups = $xp->query('//infoNotaCredito/totalConImpuestos/totalImpuesto');

        $this->assertSame(2, $groups->length);
        $first = $groups->item(0);
        $this->assertSame(['codigo', 'codigoPorcentaje', 'baseImponible', 'valor'], $this->childNames($first));
        $this->assertSame(['2', '0', '10.00', '0.00'], array_map(fn($n) => $n->textContent, iterator_to_array($xp->query('*', $first))));
        $second = $groups->item(1);
        $this->assertSame(['2', '4', '120.00', '18.00'], array_map(fn($n) => $n->textContent, iterator_to_array($xp->query('*', $second))));
    }

    public function testDetalleStructureMatchesTheSriSheet(): void
    {
        $doc = $this->load(CreditNoteXml::build($this->data()));
        $xp = new DOMXPath($doc);
        $detalles = $xp->query('//detalles/detalle');

        $this->assertSame(2, $detalles->length);
        $this->assertSame(
            ['codigoInterno', 'descripcion', 'cantidad', 'precioUnitario', 'descuento', 'precioTotalSinImpuesto', 'impuestos'],
            $this->childNames($detalles->item(0))
        );
        $this->assertSame('SKU-10', $xp->evaluate('string(codigoInterno)', $detalles->item(0)));
        $this->assertSame('Hielo & Cía', $xp->evaluate('string(descripcion)', $detalles->item(0)));
        $this->assertSame('1', $xp->evaluate('string(cantidad)', $detalles->item(0)));
        $this->assertSame('120.000000', $xp->evaluate('string(precioUnitario)', $detalles->item(0)));
        $this->assertSame('120.00', $xp->evaluate('string(precioTotalSinImpuesto)', $detalles->item(0)));
        $this->assertSame(['codigo', 'codigoPorcentaje', 'tarifa', 'baseImponible', 'valor'], $this->childNames($xp->query('impuestos/impuesto', $detalles->item(0))->item(0)));
        $this->assertSame('15.00', $xp->evaluate('string(impuestos/impuesto/tarifa)', $detalles->item(0)));
        $this->assertSame('18.00', $xp->evaluate('string(impuestos/impuesto/valor)', $detalles->item(0)));
        $this->assertSame('3', $xp->evaluate('string(cantidad)', $detalles->item(1)));
    }

    public function testDetailTaxesAddUpToTheHeaderTotals(): void
    {
        $doc = $this->load(CreditNoteXml::build($this->data()));
        $xp = new DOMXPath($doc);

        $base = 0.0;
        $tax = 0.0;
        foreach ($xp->query('//detalles/detalle/impuestos/impuesto') as $i) {
            $base += (float)$xp->evaluate('string(baseImponible)', $i);
            $tax += (float)$xp->evaluate('string(valor)', $i);
        }

        $this->assertEqualsWithDelta((float)$this->text($doc, '//infoNotaCredito/totalSinImpuestos'), $base, 0.001);
        $this->assertEqualsWithDelta((float)$this->text($doc, '//infoNotaCredito/valorModificacion'), $base + $tax, 0.001);
    }

    public function testSpecialCharactersAreEscaped(): void
    {
        $xml = CreditNoteXml::build($this->data(['motivo' => 'Cambio <b> & "prueba"']));

        $doc = $this->load($xml);
        $this->assertSame('Cambio <b> & "prueba"', $this->text($doc, '//infoNotaCredito/motivo'));
    }

    public function testMotiveIsRequired(): void
    {
        foreach (['', '   ', null] as $motivo) {
            try {
                CreditNoteXml::build($this->data(['motivo' => $motivo]));
                $this->fail('a credit note without motive must not be built');
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('motivo', strtolower($e->getMessage()));
            }
        }
    }

    public function testInvalidNumDocModificadoIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CreditNoteXml::build($this->data(['numDocModificado' => '123']));
    }

    public function testInfoAdicionalCarriesTheContactEmails(): void
    {
        $doc = $this->load(CreditNoteXml::build($this->data()));
        $xp = new DOMXPath($doc);

        $this->assertSame('cliente@example.com', $xp->evaluate('string(//infoAdicional/campoAdicional[@nombre="Email"])'));
        $this->assertSame('emisor@example.com', $xp->evaluate('string(//infoAdicional/campoAdicional[@nombre="Email Emisor"])'));
    }

    public function testInfoAdicionalIsOmittedWhenThereIsNothingToSay(): void
    {
        $doc = $this->load(CreditNoteXml::build($this->data(['emailCliente' => '', 'emailEmisor' => '', 'telefonoEmisor' => ''])));

        $this->assertSame(0, $doc->getElementsByTagName('infoAdicional')->length);
    }

    public function testAccessKeyUsesDocumentType04WithAValidCheckDigit(): void
    {
        $gen = new xmlController();
        $key = $gen->generarClaveAcceso('15122026', '04', '0951656735001', '1', '001', '001', '000000007', '12345678', '1');

        $this->assertSame(49, strlen($key));
        $this->assertSame('04', substr($key, 8, 2));
        $this->assertSame('000000007', substr($key, 30, 9));
        $this->assertSame((string)$gen->modulo11(substr($key, 0, 48)), substr($key, 48, 1));
        $this->assertSame('04', SriDocument::typeOfKey($key));
    }
}
