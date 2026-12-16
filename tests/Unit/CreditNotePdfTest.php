<?php

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/creditnote.controller.php';
require_once __DIR__ . '/../../cms/controllers/creditnotexml.controller.php';

// The PDF library is a private submodule, absent in GitHub Actions
if (is_file(__DIR__ . '/../../cms/GeneratePDFfromXML/code128.php')) {
    require_once __DIR__ . '/../../cms/controllers/creditnotepdf.controller.php';
}

/*=============================================
RIDE of a credit note: parser of the authorized XML and the PDF it renders.
=============================================*/
#[Group('pdf-submodule')]
final class CreditNotePdfTest extends TestCase
{
    private string $dir;
    private string $key = '1512202604095165673500110010010000000071234567813';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/pos-nc-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        @rmdir($this->dir);
    }

    private function authorizedXml(): string
    {
        $invoice = [10 => ['id_sale' => 10, 'id_product' => 1, 'qty' => 2, 'subtotal' => 240.00, 'discount' => 0.0, 'tax_product' => 'IVA_15']];
        $inner = CreditNoteXml::build([
            'ambiente' => '1', 'ruc' => '0951656735001', 'razonSocial' => 'EMISOR & HIJOS S.A.', 'nombreComercial' => 'TEST',
            'dirMatriz' => 'Av. Principal 123', 'dirEstablecimiento' => 'Calle 2', 'obligadoContabilidad' => 'NO',
            'estab' => '001', 'ptoEmi' => '001', 'secuencial' => '000000007', 'claveAcceso' => $this->key,
            'fechaEmision' => '15/12/2026',
            'comprador' => ['tipoIdentificacion' => '05', 'razonSocial' => 'Juan Pérez', 'identificacion' => '0912345678'],
            'numDocModificado' => '001-001-000000123', 'fechaEmisionDocSustento' => '14/12/2026',
            'motivo' => 'Devolución de producto',
            'plan' => CreditNote::plan($invoice, [], [10 => 1]),
            'productos' => [10 => ['sku' => 'SKU-10', 'title' => 'Hielo & Cía']],
            'emailCliente' => 'cliente@example.com', 'emailEmisor' => '', 'telefonoEmisor' => '',
        ]);

        return '<?xml version="1.0" encoding="utf-8"?><autorizacion><estado>AUTORIZADO</estado>'
            . '<numeroAutorizacion>' . $this->key . '</numeroAutorizacion>'
            . '<fechaAutorizacion>2026-12-15T10:30:00-05:00</fechaAutorizacion><ambiente>PRUEBAS</ambiente>'
            . '<comprobante><![CDATA[' . $inner . ']]></comprobante></autorizacion>';
    }

    public function testParserReadsTheAuthorizedCreditNote(): void
    {
        file_put_contents($this->dir . '/a.xml', $this->authorizedXml());

        $p = new CreditNoteXmlParser($this->dir . '/a.xml');

        $this->assertSame($this->key, $p->claveAcceso);
        $this->assertSame('001-001-000000007', $p->datos['numero']);
        $this->assertSame('001-001-000000123', $p->datos['numDocModificado']);
        $this->assertSame('Devolución de producto', $p->datos['motivo']);
        $this->assertSame(138.0, $p->datos['valorModificacion']);
        $this->assertSame('Hielo & Cía', $p->datos['productos'][0]['descripcion']);
        $this->assertSame('4', $p->datos['grupos'][0]['codigoPorcentaje']);
        $this->assertSame('cliente@example.com', $p->datos['infoAdicional']['Email']);
    }

    public function testParserRefusesAnInvoice(): void
    {
        file_put_contents($this->dir . '/f.xml', '<autorizacion><numeroAutorizacion>1</numeroAutorizacion><fechaAutorizacion>2026-12-15T10:00:00-05:00</fechaAutorizacion><comprobante><![CDATA[<factura/>]]></comprobante></autorizacion>');

        $this->expectException(Exception::class);
        new CreditNoteXmlParser($this->dir . '/f.xml');
    }

    public function testPdfCarriesTheModifiedInvoiceAndTheMotive(): void
    {
        file_put_contents($this->dir . '/a.xml', $this->authorizedXml());

        CreditNotePdf::generate($this->dir . '/a.xml', $this->dir . '/out.pdf', null, false);

        $pdf = file_get_contents($this->dir . '/out.pdf');
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('001-001-000000007', $pdf);
        $this->assertStringContainsString('FACTURA 001-001-000000123', $pdf);
        $this->assertStringContainsString('Devoluci', $pdf);
        $this->assertStringContainsString('VALOR TOTAL', $pdf);
        $this->assertStringContainsString('138.00', $pdf);
    }
}
