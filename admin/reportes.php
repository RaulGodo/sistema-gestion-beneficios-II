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

$campanias = consultar_campanias($conex, true);
?>

<!DOCTYPE html>
<html lang="es">

<?php include('../head.php'); ?>

<body>
    <?php include("../header.php"); ?>

    <div class="container col-lg-7 mt-4 mb-5">

        <div class="page-header">
            <i class="bi bi-file-earmark-pdf"></i>
            <h2>Reportes PDF</h2>
            <p>Elegí una campaña activa y el tipo de reporte</p>
        </div>

        <?php if (isset($_GET["error"])) { ?>
            <div class="alert alert-danger"><?= h($_GET["error"]) ?></div>
        <?php } ?>

        <?php if (!$campanias) { ?>

            <div class="alert alert-info">
                No hay campañas activas para generar reportes.
                <a href="beneficios.php">Crear una campaña</a>.
            </div>

        <?php } else { ?>

            <div class="card p-4 p-md-5">
                <form method="get" action="reporte_pdf.php">

                    <div class="mb-3">
                        <label class="form-label" for="id">Campaña</label>
                        <select name="id" id="id" class="form-select" required>
                            <?php foreach ($campanias as $c) { ?>
                                <option value="<?= (int) $c["id_beneficio"] ?>"><?= h($c["nombre"]) ?></option>
                            <?php } ?>
                        </select>
                    </div>

                    <div class="mb-4">
                        <label class="form-label" for="tipo">Tipo de reporte</label>
                        <select name="tipo" id="tipo" class="form-select" required>
                            <option value="general">Reporte general de la campaña</option>
                            <option value="productos">Reporte de productos</option>
                            <option value="vendedores">Reporte de ventas/rendiciones por vendedor</option>
                        </select>
                    </div>

                    <div class="text-center">
                        <button type="submit" class="btn btn-primary px-5">
                            <i class="bi bi-download"></i> Generar y descargar PDF
                        </button>
                        <a href="inicio_admin.php" class="btn btn-secondary">Volver</a>
                    </div>
                </form>
            </div>

        <?php } ?>

    </div>

    <?php include("../footer.php"); ?>
    <script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
</body>

</html>
