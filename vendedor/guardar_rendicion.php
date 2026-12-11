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

if ($_SERVER["REQUEST_METHOD"] != "POST" || !csrf_valido()) {
    header("Location: rendicion.php");
    exit();
}

$idUsuario = (int) $_SESSION["id_usuario"];

function volver($mensaje)
{
    header("Location: rendicion.php?error=" . urlencode($mensaje));
    exit();
}

if (!isset($_POST["monto"]) || !is_numeric($_POST["monto"])) {
    volver("El monto ingresado no es válido.");
}

$idCampania = (int) ($_POST["campania"] ?? 0);

if ($idCampania < 1) {
    volver("Seleccioná la campaña que querés rendir.");
}

$monto = round((float) $_POST["monto"], 2);

if ($monto <= 0) {
    volver("El monto debe ser mayor a cero.");
}

$conex->begin_transaction();

try {

    // Se bloquea al vendedor para que dos rendiciones simultáneas no superen lo cobrado
    $stmt = $conex->prepare("SELECT id_usuario FROM usuarios WHERE id_usuario = ? FOR UPDATE");
    $stmt->bind_param("i", $idUsuario);
    $stmt->execute();
    $stmt->get_result();

    // La campaña debe ser una en la que el vendedor tiene ventas
    $stmt = $conex->prepare(
        "SELECT 1 FROM ventas
         WHERE usuarios_id_usuario = ? AND beneficios_id_beneficio = ? AND estado = 1
         LIMIT 1"
    );
    $stmt->bind_param("ii", $idUsuario, $idCampania);
    $stmt->execute();

    if ($stmt->get_result()->num_rows == 0) {
        $conex->rollback();
        volver("La campaña seleccionada no es válida.");
    }

    // Pendiente de rendición de esa campaña (cobrado - rendido)
    $pendiente = pendiente_rendicion($conex, $idUsuario, $idCampania);

    if ($monto > $pendiente) {
        $conex->rollback();
        volver("El monto supera el dinero pendiente de rendición de esa campaña (" . fmt_monto($pendiente) . ").");
    }

    $stmt = $conex->prepare(
        "INSERT INTO rendiciones (fecha_rendicion, monto_rendido, usuarios_id_usuario, beneficios_id_beneficio)
         VALUES (CURDATE(), ?, ?, ?)"
    );
    $stmt->bind_param("dii", $monto, $idUsuario, $idCampania);
    $stmt->execute();

    $conex->commit();
} catch (Throwable $e) {

    $conex->rollback();
    volver("No se pudo registrar la rendición.");
}

header("Location: rendicion.php?ok=1");
exit();
