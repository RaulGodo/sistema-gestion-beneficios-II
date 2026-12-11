<?php
session_start();

if (
    !isset($_SESSION["dniadmin"]) ||
    $_SESSION["rol"] != "administrador"
) {
    header("Location: ../formlogin.php");
    exit();
}

require_once("../conexion.php");
require_once("../lib/pdf_reporte.php");

$id = (int) ($_GET["id"] ?? 0);
$tipo = $_GET["tipo"] ?? "";

if (!in_array($tipo, ["general", "productos", "vendedores"], true)) {
    header("Location: reportes.php?error=" . urlencode("Elegí un tipo de reporte válido."));
    exit();
}

// Los reportes se generan solo para campañas activas
$campania = consultar_campania($conex, $id, true);

if (!$campania) {
    header("Location: reportes.php?error=" . urlencode("Seleccioná una campaña activa."));
    exit();
}

$pdf = new PDFReporte("P");
$pdf->AddPage();

if ($tipo === "general") {

    $pdf->portada("Reporte general de la campaña");
    $pdf->subtitulo($campania["nombre"]);

    $alto = $pdf->imagenAjustada(
        ruta_imagen("campanias", $campania["imagen"]),
        90,
        60
    );

    if ($alto > 0) {
        $pdf->SetY($pdf->GetY() + $alto + 4);
    }

    $pdf->dato("Nombre", $campania["nombre"]);
    $pdf->dato("Descripción", $campania["descripcion"] !== "" ? $campania["descripcion"] : "-");
    $pdf->dato("Fecha de inicio", fmt_fecha($campania["fecha_inicio"]));
    $pdf->dato("Fecha de finalización", fmt_fecha($campania["fecha_fin"]));
    $pdf->dato("Estado", $campania["estado"] == 1 ? "Activa" : "Inactiva");
    $pdf->Ln(3);

    $pdf->subtitulo("Resultados");
    $pdf->dato("Monto total recaudado", fmt_monto($campania["total_recaudado"]), 68);
    $pdf->dato("Cantidad de ventas realizadas", (int) $campania["cant_ventas"], 68);
    $pdf->dato("Cantidad de productos vendidos", (int) $campania["productos_vendidos"], 68);
    $pdf->Ln(3);

    $pdf->nota(
        "Se consideran únicamente las ventas finalizadas. El monto recaudado es el dinero " .
        "efectivamente cobrado a los clientes (total vendido: " .
        fmt_monto($campania["total_vendido"]) . ")."
    );

    $archivo = "reporte_general";
} elseif ($tipo === "productos") {

    $pdf->portada("Reporte de productos");
    $pdf->dato("Campaña", $campania["nombre"], 30);
    $pdf->dato("Período", fmt_fecha($campania["fecha_inicio"]) . " al " . fmt_fecha($campania["fecha_fin"]), 30);
    $pdf->Ln(3);

    $productos = consultar_productos_campania($conex, $id);

    $titulos = ["Producto", "Precio", "Stock inicial", "Cant. vendida", "Stock actual"];
    $anchos = [70, 30, 30, 30, 30];

    $pdf->encabezadoTabla($titulos, $anchos, ["L", "R", "C", "C", "C"]);

    if (!$productos) {
        $pdf->filaTabla(["Esta campaña no tiene productos cargados.", "", "", "", ""], $titulos);
    }

    $totInicial = $totVendida = $totActual = 0;

    foreach ($productos as $i => $p) {
        $totInicial += (int) $p["stock_inicial"];
        $totVendida += (int) $p["cantidad_vendida"];
        $totActual += (int) $p["stock_actual"];

        $pdf->filaTabla([
            $p["nombre"],
            fmt_monto($p["precio"]),
            (int) $p["stock_inicial"],
            (int) $p["cantidad_vendida"],
            (int) $p["stock_actual"],
        ], $titulos, $i % 2 == 1);
    }

    if ($productos) {
        $pdf->filaTabla(["Total", "", $totInicial, $totVendida, $totActual], $titulos, true, true);
    }

    $pdf->Ln(3);
    $pdf->nota(
        "La cantidad vendida incluye solo ventas finalizadas. El stock actual refleja " .
        "además los ajustes de stock y los productos de ventas aún abiertas."
    );

    $archivo = "reporte_productos";
} else {

    $pdf->portada("Reporte de ventas y rendiciones por vendedor");
    $pdf->dato("Campaña", $campania["nombre"], 30);
    $pdf->dato("Período", fmt_fecha($campania["fecha_inicio"]) . " al " . fmt_fecha($campania["fecha_fin"]), 30);
    $pdf->Ln(3);

    $vendedores = consultar_vendedores_campania($conex, $id);

    $titulos = ["Vendedor", "Prod. vendidos", "Monto recaudado", "Total rendido", "Pendiente de rendición"];
    $anchos = [52, 28, 36, 36, 38];

    $pdf->encabezadoTabla($titulos, $anchos, ["L", "C", "R", "R", "R"]);

    if (!$vendedores) {
        $pdf->filaTabla(["No hay vendedores en esta campaña.", "", "", "", ""], $titulos);
    }

    $totProd = $totRec = $totRend = $totPend = 0;

    foreach ($vendedores as $i => $v) {
        $totProd += (int) $v["productos_vendidos"];
        $totRec += (float) $v["recaudado"];
        $totRend += (float) $v["rendido"];
        $totPend += (float) $v["pendiente"];

        $pdf->filaTabla([
            $v["apellido"] . ", " . $v["nombre"],
            (int) $v["productos_vendidos"],
            fmt_monto($v["recaudado"]),
            fmt_monto($v["rendido"]),
            fmt_monto($v["pendiente"]),
        ], $titulos, $i % 2 == 1);
    }

    if ($vendedores) {
        $pdf->filaTabla([
            "Total",
            $totProd,
            fmt_monto($totRec),
            fmt_monto($totRend),
            fmt_monto($totPend),
        ], $titulos, true, true);
    }

    $pdf->Ln(3);
    $pdf->nota(
        "Monto recaudado: dinero cobrado a los clientes. Pendiente de rendición = " .
        "monto recaudado - total rendido. Se incluyen los vendedores asignados a la campaña."
    );

    $archivo = "reporte_vendedores";
}

$slug = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '_', pdf_txt($campania["nombre"])), "_"));
$nombreArchivo = $archivo . "_" . ($slug !== "" ? $slug : "campania") . "_" . date("Ymd") . ".pdf";

$pdf->Output("D", $nombreArchivo);
