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

$idUsuario = (int) $_SESSION["id_usuario"];

// Filtros (GET)
$estado = $_GET["estado"] ?? "";
$estado = in_array($estado, ["activa", "finalizada"], true) ? $estado : "";
$buscar = trim($_GET["buscar"] ?? "");
$desde = $_GET["desde"] ?? "";
$hasta = $_GET["hasta"] ?? "";

// Fechas con formato válido (AAAA-MM-DD)
$fechaValida = function ($f) {
    $d = DateTime::createFromFormat("Y-m-d", $f);
    return $d && $d->format("Y-m-d") === $f;
};

if ($desde !== "" && !$fechaValida($desde)) {
    $desde = "";
}

if ($hasta !== "" && !$fechaValida($hasta)) {
    $hasta = "";
}

$mensaje = "";

if ($desde !== "" && $hasta !== "" && $hasta < $desde) {
    $mensaje = "La fecha \"hasta\" no puede ser anterior a la fecha \"desde\".";
    $campanias = [];
} else {
    $campanias = consultar_historial_vendedor($conex, $idUsuario, [
        "estado" => $estado,
        "buscar" => $buscar,
        "desde" => $desde,
        "hasta" => $hasta,
    ]);
}

$totProd = 0;
$totRec = 0;

foreach ($campanias as $c) {
    $totProd += (int) $c["productos_vendidos"];
    $totRec += (float) $c["recaudado"];
}

$hayFiltros = ($estado !== "" || $buscar !== "" || $desde !== "" || $hasta !== "");
?>

<!DOCTYPE html>
<html lang="es">

<?php include('../head.php'); ?>

<body>
    <?php include("../header.php"); ?>

    <div class="container mt-4 mb-5">

        <div class="page-header">
            <i class="bi bi-journal-text"></i>
            <h2>Historial de Campañas</h2>
            <p>Las campañas en las que participás o participaste</p>
        </div>

        <?php if ($mensaje !== "") { ?>
            <div class="alert alert-warning"><?= h($mensaje) ?></div>
        <?php } ?>

        <div class="card p-3 p-md-4 mb-3">
            <form method="get" class="row g-3 align-items-end">

                <div class="col-md-3">
                    <label class="form-label" for="estado">Estado</label>
                    <select name="estado" id="estado" class="form-select">
                        <option value="">Todas</option>
                        <option value="activa" <?= $estado == "activa" ? "selected" : "" ?>>Activas</option>
                        <option value="finalizada" <?= $estado == "finalizada" ? "selected" : "" ?>>Finalizadas</option>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label" for="buscar">Nombre de la campaña</label>
                    <input type="text" name="buscar" id="buscar" class="form-control"
                        value="<?= h($buscar) ?>" placeholder="Buscar...">
                </div>

                <div class="col-md-2">
                    <label class="form-label" for="desde">Inicio desde</label>
                    <input type="date" name="desde" id="desde" class="form-control" value="<?= h($desde) ?>">
                </div>

                <div class="col-md-2">
                    <label class="form-label" for="hasta">Inicio hasta</label>
                    <input type="date" name="hasta" id="hasta" class="form-control" value="<?= h($hasta) ?>">
                </div>

                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-funnel"></i> Filtrar
                    </button>
                    <?php if ($hayFiltros) { ?>
                        <a href="historial_campanias.php" class="btn btn-outline-primary">Limpiar</a>
                    <?php } ?>
                </div>

            </form>
        </div>

        <div class="card p-3 p-md-4">
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Campaña</th>
                            <th>Inicio</th>
                            <th>Fin</th>
                            <th>Estado</th>
                            <th class="text-end">Productos vendidos</th>
                            <th class="text-end">Total vendido</th>
                            <th class="text-end">Monto recaudado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$campanias) { ?>
                            <tr>
                                <td colspan="7" class="text-center">
                                    <?= $hayFiltros
                                        ? "No hay campañas que coincidan con los filtros."
                                        : "Todavía no participaste en ninguna campaña." ?>
                                </td>
                            </tr>
                        <?php } ?>

                        <?php foreach ($campanias as $c) { ?>
                            <tr>
                                <td><?= h($c["nombre"]) ?></td>
                                <td><?= fmt_fecha($c["fecha_inicio"]) ?></td>
                                <td><?= fmt_fecha($c["fecha_fin"]) ?></td>
                                <td>
                                    <?php if ($c["estado"] == 1) { ?>
                                        <span class="badge-estado badge-activo">Activa</span>
                                    <?php } else { ?>
                                        <span class="badge-estado badge-inactivo">Finalizada</span>
                                    <?php } ?>
                                </td>
                                <td class="text-end"><?= (int) $c["productos_vendidos"] ?></td>
                                <td class="text-end"><?= fmt_monto($c["total_vendido"]) ?></td>
                                <td class="text-end"><?= fmt_monto($c["recaudado"]) ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                    <?php if ($campanias) { ?>
                        <tfoot>
                            <tr class="fw-bold">
                                <td colspan="4">Total</td>
                                <td class="text-end"><?= $totProd ?></td>
                                <td></td>
                                <td class="text-end"><?= fmt_monto($totRec) ?></td>
                            </tr>
                        </tfoot>
                    <?php } ?>
                </table>
            </div>
            <p class="text-muted small mb-0">
                Monto recaudado = dinero que ya cobraste a tus clientes. Solo se cuentan ventas finalizadas.
                El filtro de fechas se aplica a la fecha de inicio de la campaña.
            </p>
        </div>

        <div class="text-center mt-4">
            <a href="inicio_vendedor.php" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i> Volver
            </a>
        </div>
    </div>

    <?php include("../footer.php"); ?>
    <script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
</body>

</html>
