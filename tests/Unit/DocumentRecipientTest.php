<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/documentrecipient.controller.php';

/*=============================================
A retried document goes to the buyer it was signed for, never to whoever the
order points at when the retry happens.
=============================================*/
final class DocumentRecipientTest extends TestCase
{
    private function xml(string $id): string
    {
        return '<factura><infoFactura><identificacionComprador>' . $id . '</identificacionComprador></infoFactura></factura>';
    }

    public function testTheEmailStoredWithTheDocumentWins(): void
    {
        $this->assertSame('buyer@example.com', DocumentRecipient::resolve('buyer@example.com', 'other@example.com', '999', '0912345678'));
        $this->assertSame('buyer@example.com', DocumentRecipient::resolve(' buyer@example.com ', null, null, null));
    }

    public function testLegacyDocumentsUseTheCurrentClientOnlyWhenItIsStillTheSignedBuyer(): void
    {
        // no stored email (document created before the column existed)
        $this->assertSame('now@example.com', DocumentRecipient::resolve('', 'now@example.com', '0912345678', '0912345678'));
        $this->assertSame('', DocumentRecipient::resolve('', 'now@example.com', '0999999999', '0912345678'));
        $this->assertSame('', DocumentRecipient::resolve(null, 'now@example.com', '0912345678', null));
        $this->assertSame('', DocumentRecipient::resolve('', 'not-an-email', '0912345678', '0912345678'));
    }

    public function testInvalidStoredEmailIsIgnored(): void
    {
        $this->assertSame('', DocumentRecipient::normalize('nope'));
        $this->assertSame('', DocumentRecipient::normalize(null));
        $this->assertSame('a@b.co', DocumentRecipient::normalize(' a@b.co '));
    }

    public function testBuyerIdentificationIsReadFromTheSignedXml(): void
    {
        $this->assertSame('0912345678', DocumentRecipient::buyerIdFromXml($this->xml('0912345678')));
        $this->assertNull(DocumentRecipient::buyerIdFromXml('<factura/>'));
        $this->assertNull(DocumentRecipient::buyerIdFromXml('not xml'));
        $this->assertNull(DocumentRecipient::buyerIdFromXml(''));
    }

    private function factura(): string
    {
        return '<factura><infoFactura><tipoIdentificacionComprador>05</tipoIdentificacionComprador>'
            . '<razonSocialComprador>Ana Perez</razonSocialComprador>'
            . '<identificacionComprador>0912345678</identificacionComprador></infoFactura></factura>';
    }

    public function testBuyerIsReadFromAnAuthorizedInvoiceWrapper(): void
    {
        $wrapper = '<autorizacion><estado>AUTORIZADO</estado><comprobante><![CDATA[' . $this->factura() . ']]></comprobante></autorizacion>';

        $this->assertSame(
            ['tipoIdentificacion' => '05', 'razonSocial' => 'Ana Perez', 'identificacion' => '0912345678'],
            DocumentRecipient::buyerFromAuthorizedXml($wrapper)
        );
    }

    public function testBuyerIsReadFromAPlainInvoiceXml(): void
    {
        $this->assertSame('0912345678', DocumentRecipient::buyerFromAuthorizedXml($this->factura())['identificacion']);
    }

    public function testIncompleteOrInvalidXmlHasNoBuyer(): void
    {
        $this->assertNull(DocumentRecipient::buyerFromAuthorizedXml('not xml'));
        $this->assertNull(DocumentRecipient::buyerFromAuthorizedXml(''));
        $this->assertNull(DocumentRecipient::buyerFromAuthorizedXml($this->xml('0912345678')));
    }
}
