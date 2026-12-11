<?php
// Base común para todos los reportes PDF del sistema (usa FPDF)

require_once __DIR__ . "/fpdf/fpdf.php";

// FPDF trabaja en Windows-1252: se convierten los textos UTF-8 (tildes, ñ)
function pdf_txt($texto)
{
    $texto = (string) $texto;
    $conv = @iconv("UTF-8", "windows-1252//TRANSLIT//IGNORE", $texto);
    return $conv === false ? $texto : $conv;
}

class PDFReporte extends FPDF
{
    public $tituloReporte = "";

    // Colores del sistema (CSS/style.css)
    private $colorPrimario = [44, 110, 99];
    private $colorOscuro = [31, 79, 71];
    private $colorClaro = [230, 240, 238];

    private $anchos = [];
    private $alineaciones = [];

    function __construct($orientacion = "P")
    {
        parent::__construct($orientacion, "mm", "A4");
        $this->SetMargins(10, 10, 10);
        $this->SetAutoPageBreak(true, 18);
        $this->AliasNbPages();
        $this->SetCreator("Sistema de Gestión de Beneficios");
    }

    function Header()
    {
        $logo = __DIR__ . "/../imagenes/logo.png";

        if (is_file($logo)) {
            try {
                $this->Image($logo, 10, 8, 14);
            } catch (Throwable $e) {
                // si el logo no se puede leer, el reporte sale igual
            }
        }

        $this->SetXY(27, 9);
        $this->SetFont("Arial", "B", 13);
        $this->SetTextColor(...$this->colorOscuro);
        $this->Cell(0, 6, pdf_txt("Sistema de Gestión de Beneficios"), 0, 1);

        $this->SetX(27);
        $this->SetFont("Arial", "", 9);
        $this->SetTextColor(100, 100, 100);
        $this->Cell(0, 5, pdf_txt("Recaudación de fondos"), 0, 1);

        $this->SetDrawColor(...$this->colorPrimario);
        $this->SetLineWidth(0.5);
        $this->Line(10, 25, $this->GetPageWidth() - 10, 25);
        $this->SetLineWidth(0.2);
        $this->SetY(29);
        $this->SetTextColor(0, 0, 0);
    }

    function Footer()
    {
        $this->SetY(-13);
        $this->SetFont("Arial", "I", 8);
        $this->SetTextColor(120, 120, 120);
        $this->Cell(0, 5, pdf_txt("Página " . $this->PageNo() . " de {nb}"), 0, 0, "C");
        $this->SetTextColor(0, 0, 0);
    }

    // Título del reporte y fecha de emisión
    function portada($titulo)
    {
        $this->tituloReporte = $titulo;

        $this->SetFont("Arial", "B", 16);
        $this->SetTextColor(...$this->colorOscuro);
        $this->MultiCell(0, 8, pdf_txt($titulo), 0, "L");

        $this->SetFont("Arial", "", 10);
        $this->SetTextColor(90, 90, 90);
        $this->Cell(0, 6, pdf_txt("Fecha de emisión: " . date("d/m/Y H:i")), 0, 1);
        $this->SetTextColor(0, 0, 0);
        $this->Ln(4);
    }

    function subtitulo($texto)
    {
        $this->SetFont("Arial", "B", 11);
        $this->SetTextColor(...$this->colorOscuro);
        $this->Cell(0, 7, pdf_txt($texto), 0, 1);
        $this->SetTextColor(0, 0, 0);
    }

    // Línea "Etiqueta: valor"
    function dato($etiqueta, $valor, $anchoEtiqueta = 48)
    {
        $this->SetFont("Arial", "B", 10);
        $this->Cell($anchoEtiqueta, 6, pdf_txt($etiqueta . ":"), 0, 0);
        $this->SetFont("Arial", "", 10);
        $this->MultiCell(0, 6, pdf_txt($valor), 0, "L");
    }

    function nota($texto)
    {
        $this->SetFont("Arial", "I", 8);
        $this->SetTextColor(110, 110, 110);
        $this->MultiCell(0, 4, pdf_txt($texto), 0, "L");
        $this->SetTextColor(0, 0, 0);
    }

    /* ---------- Tablas ---------- */

    function encabezadoTabla($titulos, $anchos, $alineaciones = [])
    {
        $this->anchos = $anchos;
        $this->alineaciones = $alineaciones;

        $this->SetFont("Arial", "B", 9);
        $this->SetFillColor(...$this->colorPrimario);
        $this->SetTextColor(255, 255, 255);
        $this->SetDrawColor(...$this->colorPrimario);

        foreach ($titulos as $i => $t) {
            $this->Cell($anchos[$i], 8, pdf_txt($t), 1, 0, "C", true);
        }

        $this->Ln();
        $this->SetTextColor(0, 0, 0);
        $this->SetDrawColor(200, 205, 205);
    }

    // Fila con alto automático según el texto más largo
    function filaTabla($celdas, $titulos = null, $relleno = false, $negrita = false)
    {
        $this->SetFont("Arial", $negrita ? "B" : "", 9);

        $altoLinea = 5.5;
        $maxLineas = 1;

        foreach ($celdas as $i => $c) {
            $maxLineas = max($maxLineas, $this->contarLineas($this->anchos[$i], pdf_txt($c)));
        }

        $alto = $altoLinea * $maxLineas + 1;

        // Si la fila no entra en la página, se pasa a la siguiente y se repite el encabezado
        if ($this->GetY() + $alto > $this->PageBreakTrigger) {
            $this->AddPage($this->CurOrientation);

            if ($titulos !== null) {
                $this->encabezadoTabla($titulos, $this->anchos, $this->alineaciones);
                $this->SetFont("Arial", $negrita ? "B" : "", 9);
            }
        }

        $x = $this->GetX();
        $y = $this->GetY();

        if ($relleno) {
            $this->SetFillColor(...$this->colorClaro);
        }

        foreach ($celdas as $i => $c) {
            $w = $this->anchos[$i];
            $a = $this->alineaciones[$i] ?? "L";

            $this->Rect($x, $y, $w, $alto, $relleno ? "DF" : "D");
            $this->SetXY($x, $y + 0.5);
            $this->MultiCell($w, $altoLinea, pdf_txt($c), 0, $a);
            $x += $w;
        }

        $this->SetXY(10, $y + $alto);
    }

    // Cantidad de líneas que ocupa un texto dentro de una celda de ancho $w
    private function contarLineas($w, $texto)
    {
        $cw = $this->CurrentFont["cw"];
        $wmax = ($w - 2 * $this->cMargin) * 1000 / $this->FontSize;
        $s = str_replace("\r", "", $texto);
        $nb = strlen($s);

        if ($nb > 0 && $s[$nb - 1] == "\n") {
            $nb--;
        }

        $sep = -1;
        $i = 0;
        $j = 0;
        $l = 0;
        $nl = 1;

        while ($i < $nb) {
            $c = $s[$i];

            if ($c == "\n") {
                $i++;
                $sep = -1;
                $j = $i;
                $l = 0;
                $nl++;
                continue;
            }

            if ($c == " ") {
                $sep = $i;
            }

            $l += $cw[$c];

            if ($l > $wmax) {
                if ($sep == -1) {
                    if ($i == $j) {
                        $i++;
                    }
                } else {
                    $i = $sep + 1;
                }

                $sep = -1;
                $j = $i;
                $l = 0;
                $nl++;
            } else {
                $i++;
            }
        }

        return $nl;
    }

    // Dibuja una imagen ajustada a un recuadro en la posición actual.
    // Devuelve el alto que ocupó (0 si no hay imagen o no se pudo leer).
    function imagenAjustada($ruta, $maxAncho, $maxAlto)
    {
        if (!$ruta) {
            return 0;
        }

        $info = @getimagesize($ruta);

        if (!$info) {
            return 0;
        }

        $escala = min($maxAncho / $info[0], $maxAlto / $info[1]);
        $w = $info[0] * $escala;
        $h = $info[1] * $escala;

        // Si no entra en lo que queda de página, pasa a la siguiente
        if ($this->GetY() + $h > $this->PageBreakTrigger) {
            $this->AddPage($this->CurOrientation);
        }

        try {
            $this->Image($ruta, $this->GetX(), $this->GetY(), $w, $h);
        } catch (Throwable $e) {
            return 0;
        }

        return $h;
    }
}
