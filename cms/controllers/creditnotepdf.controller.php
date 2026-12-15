<?php

/*=============================================
RIDE (PDF) of an authorized credit note (nota de crédito, SRI codDoc 04).

The invoice RIDE generator lives in the cms/GeneratePDFfromXML submodule and
only understands <factura>, so credit notes get their own parser and layout
here, reusing the submodule's FPDF + Code128 barcode classes (read only).

FPDF writes plain text (no HTML), so there is nothing to escape for markup;
text is converted to ISO-8859-1 as FPDF requires.
=============================================*/

require_once __DIR__ . '/../GeneratePDFfromXML/code128.php';

/*=============================================
Reads the "autorizacion" XML saved by SriController::guardarXmlAutorizado
=============================================*/
class CreditNoteXmlParser
{
	public $claveAcceso;
	public $datos = array();

	public function __construct($rutaXml)
	{
		if (!file_exists($rutaXml)) {
			throw new Exception("Archivo no encontrado: " . $rutaXml);
		}

		$autorizacion = simplexml_load_string(file_get_contents($rutaXml));
		$nc = $autorizacion ? simplexml_load_string((string)$autorizacion->comprobante) : false;

		if (!$autorizacion || !$nc || $nc->getName() !== "notaCredito") {
			throw new Exception("El XML autorizado no es una nota de crédito válida.");
		}

		$info = $nc->infoNotaCredito;
		$this->claveAcceso = (string)$autorizacion->numeroAutorizacion;

		$this->datos = array(
			"fechaAutorizacion"       => date("Y-m-d H:i:s", strtotime((string)$autorizacion->fechaAutorizacion)),
			"ambiente"                => (string)$nc->infoTributaria->ambiente === "2" ? "PRODUCCIÓN" : "PRUEBAS",
			"razonSocial"             => (string)$nc->infoTributaria->razonSocial,
			"nombreComercial"         => (string)$nc->infoTributaria->nombreComercial,
			"ruc"                     => (string)$nc->infoTributaria->ruc,
			"dirMatriz"               => (string)$nc->infoTributaria->dirMatriz,
			"dirEstablecimiento"      => (string)$info->dirEstablecimiento,
			"obligadoContabilidad"    => (string)$info->obligadoContabilidad,
			"numero"                  => (string)$nc->infoTributaria->estab . "-" . (string)$nc->infoTributaria->ptoEmi . "-" . (string)$nc->infoTributaria->secuencial,
			"razonSocialComprador"    => (string)$info->razonSocialComprador,
			"identificacionComprador" => (string)$info->identificacionComprador,
			"fechaEmision"            => (string)$info->fechaEmision,
			"numDocModificado"        => (string)$info->numDocModificado,
			"fechaEmisionDocSustento" => (string)$info->fechaEmisionDocSustento,
			"motivo"                  => (string)$info->motivo,
			"totalSinImpuestos"       => (float)$info->totalSinImpuestos,
			"valorModificacion"       => (float)$info->valorModificacion,
			"grupos"                  => $this->grupos($info->totalConImpuestos),
			"productos"               => $this->productos($nc),
			"infoAdicional"           => $this->infoAdicional($nc),
		);
	}

	private function grupos($totalConImpuestos)
	{
		$grupos = array();

		foreach ($totalConImpuestos->totalImpuesto as $t) {
			$grupos[] = array(
				"codigoPorcentaje" => (string)$t->codigoPorcentaje,
				"base"             => (float)$t->baseImponible,
				"valor"            => (float)$t->valor
			);
		}

		return $grupos;
	}

	private function productos($nc)
	{
		$productos = array();

		foreach ($nc->detalles->detalle as $d) {
			$productos[] = array(
				"codigo"         => (string)$d->codigoInterno,
				"descripcion"    => (string)$d->descripcion,
				"cantidad"       => (string)$d->cantidad,
				"precioUnitario" => (string)$d->precioUnitario,
				"descuento"      => (string)$d->descuento,
				"total"          => (string)$d->precioTotalSinImpuesto
			);
		}

		return $productos;
	}

	private function infoAdicional($nc)
	{
		$info = array();

		if (isset($nc->infoAdicional)) {
			foreach ($nc->infoAdicional->children() as $campo) {
				$info[(string)$campo["nombre"]] = (string)$campo;
			}
		}

		return $info;
	}
}

class CreditNotePdf
{
	const TAX_LABELS = array(
		"0" => "SUBTOTAL 0%",
		"2" => "SUBTOTAL 12%",
		"4" => "SUBTOTAL 15%",
		"6" => "NO OBJETO DE IMPUESTO",
		"7" => "EXENTO DE IVA"
	);

	const IVA_LABELS = array("2" => "IVA 12%", "4" => "IVA 15%");

	private static function t($text)
	{
		return mb_convert_encoding((string)$text, "ISO-8859-1", "UTF-8");
	}

	private static function money($value)
	{
		return "$ " . number_format((float)$value, 2, ".", ",");
	}

	/*=============================================
	Generates the PDF for an authorized XML. $logo is a path accepted by
	resolveLogo() or null; $compress=false keeps the PDF text greppable (tests).
	Returns the parser (claveAcceso, datos).
	=============================================*/
	public static function generate($rutaXml, $rutaPdf, $logo = null, $compress = true)
	{
		$parser = new CreditNoteXmlParser($rutaXml);
		$d = $parser->datos;

		$pdf = new PDF_Code128("P", "mm");
		$pdf->SetCompression($compress);
		$pdf->AddPage();

		$imagen = self::resolveLogo($logo);
		if ($imagen) {
			$pdf->Image($imagen["path"], 125, 10, 80, 40, $imagen["type"]);
		}

		$pdf->SetFont("Arial", "B", 17);
		$pdf->SetXY(10, 12);
		$pdf->Cell(110, 5, self::t($d["razonSocial"]), 0, 1, "L");

		// Issuer box (right)
		$pdf->SetFont("Arial", "", 10);
		$pdf->SetXY(125, 60);
		$pdf->MultiCell(80, 6, self::t(
			$d["razonSocial"] . "\n" .
			"DIR MATRIZ: " . $d["dirMatriz"] . "\n" .
			"DIR SUCURSAL: " . $d["dirEstablecimiento"] . "\n" .
			"OBLIGADO A LLEVAR CONTABILIDAD: " . $d["obligadoContabilidad"]
		), 1);

		// Document box (left)
		$x0 = 10;
		$y0 = 25;
		$w = 110;
		$pad = 2;
		$pdf->Rect($x0, $y0, $w, 60);
		$pdf->SetFont("Arial", "B", 11);
		$pdf->SetXY($x0 + $pad, $y0 + $pad);
		$pdf->Cell($w - 2 * $pad, 6, self::t("NOTA DE CRÉDITO Nº " . $d["numero"]), 0, 1, "L");
		$pdf->SetFont("Arial", "", 9);
		$pdf->SetX($x0 + $pad);
		$pdf->MultiCell($w - 2 * $pad, 5, self::t(
			"RUC: " . $d["ruc"] . "\n" .
			"NO. AUTORIZACIÓN: " . $parser->claveAcceso . "\n" .
			"FECHA AUT.: " . $d["fechaAutorizacion"] . "\n" .
			"AMBIENTE: " . $d["ambiente"] . "   EMISIÓN: NORMAL"
		), 0, "L");
		$yLabel = $pdf->GetY();
		$pdf->SetXY($x0 + $pad, $yLabel);
		$pdf->Cell($w - 2 * $pad, 5, "CLAVE DE ACCESO", 0, 1, "L");
		$yBar = $yLabel + 5 + $pad;
		$pdf->Code128($x0 + $pad, $yBar, $parser->claveAcceso, $w - 2 * $pad, 14);
		$pdf->SetXY($x0 + $pad, $yBar + 14 + 1);
		$pdf->SetFont("Arial", "", 8);
		$pdf->Cell($w - 2 * $pad, 4, $parser->claveAcceso, 0, 1, "C");

		// Buyer and modified document
		$pdf->SetY(max($pdf->GetY(), 90) + 4);
		$pdf->SetFont("Arial", "", 9);
		$pdf->MultiCell(195, 6, self::t(
			"RAZÓN SOCIAL / NOMBRES Y APELLIDOS: " . $d["razonSocialComprador"] . "\n" .
			"RUC/CI: " . $d["identificacionComprador"] . "\n" .
			"FECHA DE EMISIÓN: " . $d["fechaEmision"] . "\n" .
			"COMPROBANTE QUE SE MODIFICA: FACTURA " . $d["numDocModificado"] . "\n" .
			"FECHA EMISIÓN (COMPROBANTE A MODIFICAR): " . $d["fechaEmisionDocSustento"] . "\n" .
			"RAZÓN DE MODIFICACIÓN: " . $d["motivo"]
		), 1, "L");

		// Detail
		$pdf->Ln(4);
		$header = array("Cod", "Cant", "Descripción", "P.Unit", "Desc", "Total");
		$widths = array(26, 12, 94, 23, 20, 20);
		$pdf->SetFont("Arial", "B", 9);
		foreach ($header as $i => $col) {
			$pdf->Cell($widths[$i], 6, self::t($col), 1, 0, "C");
		}
		$pdf->Ln();
		$pdf->SetFont("Arial", "", 8);
		foreach ($d["productos"] as $p) {
			$pdf->Cell($widths[0], 6, self::t($p["codigo"]), 1, 0, "C");
			$pdf->Cell($widths[1], 6, $p["cantidad"], 1, 0, "R");
			$pdf->Cell($widths[2], 6, self::t(mb_strimwidth($p["descripcion"], 0, 60, "...", "UTF-8")), 1, 0, "L");
			$pdf->Cell($widths[3], 6, $p["precioUnitario"], 1, 0, "R");
			$pdf->Cell($widths[4], 6, $p["descuento"], 1, 0, "R");
			$pdf->Cell($widths[5], 6, $p["total"], 1, 0, "R");
			$pdf->Ln();
		}

		// Additional info (left) and totals (right)
		$pdf->Ln(6);
		$yStart = $pdf->GetY();
		$texto = "INFORMACIÓN ADICIONAL\n";
		foreach ($d["infoAdicional"] as $nombre => $valor) {
			$texto .= $nombre . ": " . $valor . "\n";
		}
		$pdf->SetXY(10, $yStart);
		$pdf->MultiCell(110, 6, self::t($texto), 1, "L");
		$yInfoEnd = $pdf->GetY();

		$filas = array();
		foreach ($d["grupos"] as $g) {
			$filas[] = array(self::TAX_LABELS[$g["codigoPorcentaje"]] ?? ("SUBTOTAL " . $g["codigoPorcentaje"]), $g["base"]);
		}
		foreach ($d["grupos"] as $g) {
			if (isset(self::IVA_LABELS[$g["codigoPorcentaje"]])) {
				$filas[] = array(self::IVA_LABELS[$g["codigoPorcentaje"]], $g["valor"]);
			}
		}
		$filas[] = array("VALOR TOTAL:", $d["valorModificacion"]);

		$pdf->SetFont("Arial", "", 9);
		$pdf->SetXY(125, $yStart);
		foreach ($filas as $fila) {
			$pdf->SetX(125);
			$pdf->Cell(55, 6, self::t($fila[0]), 1, 0, "R");
			$pdf->Cell(25, 6, self::money($fila[1]), 1, 1, "R");
		}

		$pdf->SetY(max($yInfoEnd, $pdf->GetY()) + 4);

		$directorio = dirname($rutaPdf);
		if (!file_exists($directorio)) {
			mkdir($directorio, 0777, true);
		}

		$pdf->Output("F", $rutaPdf);

		return $parser;
	}

	private static function resolveLogo($logo)
	{
		if (!$logo) {
			return null;
		}

		$logo = urldecode($logo);
		$path = parse_url($logo, PHP_URL_PATH) ?: $logo;
		$rutaCms = realpath(__DIR__ . "/..");
		$candidatos = array($logo, $rutaCms . "/" . ltrim($path, "/"), $rutaCms . "/views/assets/files/" . basename($path));

		foreach ($candidatos as $candidato) {
			if (!is_string($candidato) || !is_file($candidato)) {
				continue;
			}

			$info = @getimagesize($candidato);
			$tipo = $info[2] ?? null;

			if ($tipo === IMAGETYPE_JPEG) {
				return array("path" => $candidato, "type" => "JPG");
			}
			if ($tipo === IMAGETYPE_PNG) {
				return array("path" => $candidato, "type" => "PNG");
			}
		}

		return null;
	}
}
