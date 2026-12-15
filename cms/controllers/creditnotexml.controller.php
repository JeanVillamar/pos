<?php

require_once __DIR__ . '/creditnote.controller.php';

/*=============================================
SRI notaCredito v1.1.0 XML (codDoc 04), built from a CreditNote::plan() result.

The official XSD is not in the repository (cms/xsd only has factura), so the
element names and order follow the SRI "ficha técnica" structure:

  infoTributaria: ambiente tipoEmision razonSocial nombreComercial ruc claveAcceso
                  codDoc estab ptoEmi secuencial dirMatriz
  infoNotaCredito: fechaEmision dirEstablecimiento tipoIdentificacionComprador
                  razonSocialComprador identificacionComprador obligadoContabilidad
                  codDocModificado numDocModificado fechaEmisionDocSustento
                  totalSinImpuestos valorModificacion moneda totalConImpuestos motivo
  detalle: codigoInterno descripcion cantidad precioUnitario descuento
           precioTotalSinImpuesto impuestos
(contribuyenteEspecial / rise are optional and not used by this POS.)

Pure: no I/O, no session; every text goes through createTextNode so "&" or "<"
in a product name or motive can never break the document.
=============================================*/
class CreditNoteXml
{
	public static function build(array $d): string
	{
		$motivo = CreditNote::cleanMotive($d['motivo'] ?? null);

		if ($motivo === null) {
			throw new InvalidArgumentException("El motivo de la nota de crédito es obligatorio (1 a " . CreditNote::MOTIVE_MAX . " caracteres).");
		}

		if (CreditNote::numDocModificado($d['numDocModificado'] ?? null) === null) {
			throw new InvalidArgumentException("numDocModificado inválido: se espera estab-pto-secuencial de la factura.");
		}

		if (empty($d['plan']['ok'])) {
			throw new InvalidArgumentException("No hay líneas válidas para la nota de crédito.");
		}

		$plan = $d['plan'];
		$doc = new DOMDocument('1.0', 'UTF-8');
		$doc->formatOutput = true;

		$root = $doc->createElement('notaCredito');
		$root->setAttribute('id', 'comprobante');
		$root->setAttribute('version', '1.1.0');
		$doc->appendChild($root);

		$tributaria = self::node($doc, $root, 'infoTributaria');
		self::text($doc, $tributaria, 'ambiente', $d['ambiente']);
		self::text($doc, $tributaria, 'tipoEmision', '1');
		self::text($doc, $tributaria, 'razonSocial', $d['razonSocial']);
		self::text($doc, $tributaria, 'nombreComercial', $d['nombreComercial']);
		self::text($doc, $tributaria, 'ruc', $d['ruc']);
		self::text($doc, $tributaria, 'claveAcceso', $d['claveAcceso']);
		self::text($doc, $tributaria, 'codDoc', SriDocument::CREDIT_NOTE);
		self::text($doc, $tributaria, 'estab', $d['estab']);
		self::text($doc, $tributaria, 'ptoEmi', $d['ptoEmi']);
		self::text($doc, $tributaria, 'secuencial', $d['secuencial']);
		self::text($doc, $tributaria, 'dirMatriz', $d['dirMatriz']);

		$info = self::node($doc, $root, 'infoNotaCredito');
		self::text($doc, $info, 'fechaEmision', $d['fechaEmision']);
		self::text($doc, $info, 'dirEstablecimiento', $d['dirEstablecimiento']);
		self::text($doc, $info, 'tipoIdentificacionComprador', $d['comprador']['tipoIdentificacion']);
		self::text($doc, $info, 'razonSocialComprador', $d['comprador']['razonSocial']);
		self::text($doc, $info, 'identificacionComprador', $d['comprador']['identificacion']);
		self::text($doc, $info, 'obligadoContabilidad', $d['obligadoContabilidad']);
		self::text($doc, $info, 'codDocModificado', SriDocument::INVOICE);
		self::text($doc, $info, 'numDocModificado', $d['numDocModificado']);
		self::text($doc, $info, 'fechaEmisionDocSustento', $d['fechaEmisionDocSustento']);
		self::text($doc, $info, 'totalSinImpuestos', self::money($plan['totals']['subtotal']));
		self::text($doc, $info, 'valorModificacion', self::money($plan['totals']['total']));
		self::text($doc, $info, 'moneda', 'DOLAR');

		$totalConImpuestos = self::node($doc, $info, 'totalConImpuestos');
		foreach ($plan['totals']['groups'] as $group) {
			$impuesto = self::node($doc, $totalConImpuestos, 'totalImpuesto');
			self::text($doc, $impuesto, 'codigo', $group['codigo']);
			self::text($doc, $impuesto, 'codigoPorcentaje', $group['codigoPorcentaje']);
			self::text($doc, $impuesto, 'baseImponible', self::money($group['base']));
			self::text($doc, $impuesto, 'valor', self::money($group['valor']));
		}

		self::text($doc, $info, 'motivo', $motivo);

		$detalles = self::node($doc, $root, 'detalles');
		foreach ($plan['lines'] as $line) {
			$producto = $d['productos'][$line['id_sale']] ?? ['sku' => (string)$line['id_product'], 'title' => 'Producto'];

			$detalle = self::node($doc, $detalles, 'detalle');
			self::text($doc, $detalle, 'codigoInterno', $producto['sku']);
			self::text($doc, $detalle, 'descripcion', $producto['title']);
			self::text($doc, $detalle, 'cantidad', (string)$line['qty']);
			self::text($doc, $detalle, 'precioUnitario', number_format($line['price'], 6, '.', ''));
			self::text($doc, $detalle, 'descuento', self::money($line['discount']));
			self::text($doc, $detalle, 'precioTotalSinImpuesto', self::money($line['subtotal']));

			$impuestos = self::node($doc, $detalle, 'impuestos');
			$impuesto = self::node($doc, $impuestos, 'impuesto');
			self::text($doc, $impuesto, 'codigo', '2');
			self::text($doc, $impuesto, 'codigoPorcentaje', $line['tax_code']);
			self::text($doc, $impuesto, 'tarifa', $line['tax_rate']);
			self::text($doc, $impuesto, 'baseImponible', self::money($line['subtotal']));
			self::text($doc, $impuesto, 'valor', self::money($line['tax']));
		}

		$extras = array(
			'Email' => trim((string)($d['emailCliente'] ?? '')),
			'Email Emisor' => trim((string)($d['emailEmisor'] ?? '')),
			'Telefono Emisor' => trim((string)($d['telefonoEmisor'] ?? '')),
		);
		$extras = array_filter($extras, static fn($v) => $v !== '');

		if (count($extras) > 0) {
			$adicional = self::node($doc, $root, 'infoAdicional');
			foreach ($extras as $nombre => $valor) {
				$campo = self::text($doc, $adicional, 'campoAdicional', $valor);
				$campo->setAttribute('nombre', $nombre);
			}
		}

		return $doc->saveXML();
	}

	private static function node(DOMDocument $doc, DOMElement $parent, string $name): DOMElement
	{
		return $parent->appendChild($doc->createElement($name));
	}

	private static function text(DOMDocument $doc, DOMElement $parent, string $name, $value): DOMElement
	{
		$el = $doc->createElement($name);
		$el->appendChild($doc->createTextNode((string)$value));

		return $parent->appendChild($el);
	}

	private static function money($value): string
	{
		return number_format((float)$value, 2, '.', '');
	}
}
