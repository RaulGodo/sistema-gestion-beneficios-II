<?php
session_start();

if (
    !isset($_SESSION["dnivendedor"]) ||
    $_SESSION["rol"] != "vendedor"
) {
    header("Location: ../formlogin.php");
    exit();
}

require_once("../conexion.php");
require_once("../lib/pdf_reporte.php");

$idUsuario = (int) $_SESSION["id_usuario"];

$stmt = $conex->prepare("SELECT nombre, apellido, dni FROM usuarios WHERE id_usuario = ?");
$stmt->bind_param("i", $idUsuario);
$stmt->execute();
$vendedor = $stmt->get_result()->fetch_assoc();

// Todas las campañas del vendedor (activas y finalizadas) con rendido y pendiente
$campanias = consultar_historial_vendedor($conex, $idUsuario);

foreach ($campanias as $i => $c) {
    $stmt = $conex->prepare(
        "SELECT COALESCE(SUM(monto_rendido), 0) AS total
         FROM rendiciones
         WHERE usuarios_id_usuario = ? AND beneficios_id_beneficio = ?"
    );
    $stmt->bind_param("ii", $idUsuario, $c["id_beneficio"]);
    $stmt->execute();
    $campanias[$i]["rendido"] = (float) $stmt->get_result()->fetch_assoc()["total"];
    $campanias[$i]["pendiente"] = round((float) $c["recaudado"] - $campanias[$i]["rendido"], 2);
}

// Detalle de ventas finalizadas
$stmt = $conex->prepare(
    "SELECT v.id_venta, v.fecha_venta, v.cliente, v.total, b.nombre AS campania,
            (SELECT COALESCE(SUM(d.cantidad), 0)
               FROM detalle_venta d WHERE d.ventas_id_venta = v.id_venta) AS productos,
            (SELECT COALESCE(SUM(p.monto), 0)
               FROM pagos p WHERE p.ventas_id_venta = v.id_venta) AS cobrado
     FROM ventas v
     INNER JOIN beneficios b ON b.id_beneficio = v.beneficios_id_beneficio
     WHERE v.usuarios_id_usuario = ? AND v.estado = 1
     ORDER BY v.fecha_venta DESC, v.id_venta DESC"
);
$stmt->bind_param("i", $idUsuario);
$stmt->execute();
$ventas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pdf = new PDFReporte("P");
$pdf->AddPage();
$pdf->portada("Reporte Resumen para Vendedor " . $vendedor["nombre"] . " " . $vendedor["apellido"]);

// Totales generales
$totProd = $totVendido = $totRec = $totRend = $totPend = 0;

foreach ($campanias as $c) {
    $totProd += (int) $c["productos_vendidos"];
    $totVendido += (float) $c["total_vendido"];
    $totRec += (float) $c["recaudado"];
    $totRend += (float) $c["rendido"];
    $totPend += (float) $c["pendiente"];
}

$pdf->subtitulo("Resumen general");
$pdf->dato("Productos vendidos", $totProd, 62);
$pdf->dato("Monto por ventas", fmt_monto($totVendido), 62);
$pdf->dato("Monto cobrado (recaudado)", fmt_monto($totRec), 62);
$pdf->dato("Total rendido/entregado", fmt_monto($totRend), 62);
$pdf->dato("Pendiente de rendición", fmt_monto($totPend), 62);
$pdf->Ln(4);

// Detalle por campaña
$pdf->subtitulo("Detalle por campaña");

$titulos = ["Campaña", "Prod. vendidos", "Monto por ventas", "Total rendido", "Pendiente de rendición"];
$anchos = [50, 24, 38, 38, 40];

$pdf->encabezadoTabla($titulos, $anchos, ["L", "C", "R", "R", "R"]);

if (!$campanias) {
    $pdf->filaTabla(["Todavía no participaste en ninguna campaña.", "", "", "", ""], $titulos);
}

foreach ($campanias as $i => $c) {
    $pdf->filaTabla([
        $c["nombre"],
        (int) $c["productos_vendidos"],
        fmt_monto($c["total_vendido"]),
        fmt_monto($c["rendido"]),
        fmt_monto($c["pendiente"]),
    ], $titulos, $i % 2 == 1);
}

if ($campanias) {
    $pdf->filaTabla(["Total", $totProd, fmt_monto($totVendido), fmt_monto($totRend), fmt_monto($totPend)], $titulos, true, true);
}

$pdf->Ln(6);

// Detalle de ventas
$pdf->subtitulo("Detalle de ventas");

$titulosV = ["Fecha", "Cliente", "Campaña", "Prod.", "Total", "Cobrado"];
$anchosV = [22, 42, 44, 14, 34, 34];

$pdf->encabezadoTabla($titulosV, $anchosV, ["C", "L", "L", "C", "R", "R"]);

if (!$ventas) {
    $pdf->filaTabla(["No registraste ventas finalizadas.", "", "", "", "", ""], $titulosV);
}

foreach ($ventas as $i => $v) {
    $pdf->filaTabla([
        fmt_fecha($v["fecha_venta"]),
        $v["cliente"],
        $v["campania"],
        (int) $v["productos"],
        fmt_monto($v["total"]),
        fmt_monto($v["cobrado"]),
    ], $titulosV, $i % 2 == 1);
}

$pdf->Ln(3);
$pdf->nota(
    "Pendiente de rendición = monto cobrado - total rendido. Solo se incluyen ventas finalizadas."
);

$slug = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '_', pdf_txt($vendedor["apellido"] . " " . $vendedor["nombre"])), "_"));

$pdf->Output("D", "reporte_resumen_vendedor_" . ($slug !== "" ? $slug : "vendedor") . "_" . date("Ymd") . ".pdf");
