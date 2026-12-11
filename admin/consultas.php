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

$vista = ($_GET["vista"] ?? "campanias") === "vendedores" ? "vendedores" : "campanias";

$campanias = consultar_campanias($conex, true);
?>

<!DOCTYPE html>
<html lang="es">

<?php include('../head.php'); ?>

<body>
    <?php include("../header.php"); ?>

    <div class="container mt-4 mb-5">

        <div class="page-header">
            <i class="bi bi-search"></i>
            <h2>Consultas</h2>
            <p>Resultados de tus campañas de recaudación activas</p>
        </div>

        <ul class="nav nav-pills mb-3">
            <li class="nav-item">
                <a class="nav-link <?= $vista == "campanias" ? "active" : "" ?>"
                    href="consultas.php?vista=campanias">Campañas activas</a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $vista == "vendedores" ? "active" : "" ?>"
                    href="consultas.php?vista=vendedores">Vendedores por campaña</a>
            </li>
        </ul>

        <?php if (!$campanias) { ?>

            <div class="alert alert-info">
                No hay campañas activas. Podés crear una desde
                <a href="beneficios.php">Beneficios</a>.
            </div>

        <?php } elseif ($vista == "campanias") { ?>

            <div class="card p-3 p-md-4">
                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Imagen</th>
                                <th>Campaña</th>
                                <th>Inicio</th>
                                <th>Fin</th>
                                <th>Estado</th>
                                <th class="text-end">Ventas</th>
                                <th class="text-end">Productos vendidos</th>
                                <th class="text-end">Total vendido</th>
                                <th class="text-end">Total recaudado</th>
                                <th>PDF</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($campanias as $c) {
                                $img = url_imagen("campanias", $c["imagen"]);
                            ?>
                                <tr>
                                    <td>
                                        <?php if ($img) { ?>
                                            <img src="<?= h($img) ?>" alt="" style="width:70px;height:50px;object-fit:cover;border-radius:6px;">
                                        <?php } else { ?>
                                            <span class="text-muted small">Sin imagen</span>
                                        <?php } ?>
                                    </td>
                                    <td><?= h($c["nombre"]) ?></td>
                                    <td><?= fmt_fecha($c["fecha_inicio"]) ?></td>
                                    <td><?= fmt_fecha($c["fecha_fin"]) ?></td>
                                    <td><span class="badge-estado badge-activo">Activa</span></td>
                                    <td class="text-end"><?= (int) $c["cant_ventas"] ?></td>
                                    <td class="text-end"><?= (int) $c["productos_vendidos"] ?></td>
                                    <td class="text-end"><?= fmt_monto($c["total_vendido"]) ?></td>
                                    <td class="text-end"><?= fmt_monto($c["total_recaudado"]) ?></td>
                                    <td>
                                        <a class="btn btn-outline-primary btn-sm"
                                            href="reporte_pdf.php?tipo=general&id=<?= (int) $c["id_beneficio"] ?>">
                                            <i class="bi bi-file-earmark-pdf"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
                <p class="text-muted small mb-0">
                    Total recaudado = dinero efectivamente cobrado. Solo se cuentan ventas finalizadas.
                </p>
            </div>

        <?php } else { ?>

            <?php foreach ($campanias as $c) {
                $vendedores = consultar_vendedores_campania($conex, $c["id_beneficio"]);
            ?>
                <div class="card p-3 p-md-4 mb-4">

                    <div class="d-flex justify-content-between align-items-center flex-wrap mb-2">
                        <h5 class="mb-0"><?= h($c["nombre"]) ?></h5>
                        <a class="btn btn-outline-primary btn-sm"
                            href="reporte_pdf.php?tipo=vendedores&id=<?= (int) $c["id_beneficio"] ?>">
                            <i class="bi bi-file-earmark-pdf"></i> Reporte PDF
                        </a>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Vendedor</th>
                                    <th class="text-end">Productos vendidos</th>
                                    <th class="text-end">Monto recaudado</th>
                                    <th class="text-end">Total rendido</th>
                                    <th class="text-end">Pendiente de rendición</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$vendedores) { ?>
                                    <tr>
                                        <td colspan="5" class="text-center">Sin vendedores asignados.</td>
                                    </tr>
                                <?php } ?>
                                <?php foreach ($vendedores as $v) { ?>
                                    <tr>
                                        <td><?= h($v["apellido"] . ", " . $v["nombre"]) ?></td>
                                        <td class="text-end"><?= (int) $v["productos_vendidos"] ?></td>
                                        <td class="text-end"><?= fmt_monto($v["recaudado"]) ?></td>
                                        <td class="text-end"><?= fmt_monto($v["rendido"]) ?></td>
                                        <td class="text-end">
                                            <?php if ($v["pendiente"] > 0) { ?>
                                                <span class="badge-estado" style="background-color:#f8d7da; color:#842029;">
                                                    <?= fmt_monto($v["pendiente"]) ?>
                                                </span>
                                            <?php } else { ?>
                                                <span class="badge-estado badge-activo"><?= fmt_monto($v["pendiente"]) ?></span>
                                            <?php } ?>
                                        </td>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php } ?>

        <?php } ?>

        <div class="text-center mt-4">
            <a href="inicio_admin.php" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i> Volver
            </a>
        </div>
    </div>

    <?php include("../footer.php"); ?>
    <script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
</body>

</html>
