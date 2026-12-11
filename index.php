<?php
if (session_status() == PHP_SESSION_NONE) {
  session_start();
}

require_once("conexion.php");

// Campaña activa creada más recientemente (cambia sola al crear/activar otra nueva)
$campaniaDestacada = null;

$res = $conex->query(
  "SELECT id_beneficio, nombre, descripcion, fecha_fin, imagen
   FROM beneficios
   WHERE estado = 1
   ORDER BY id_beneficio DESC
   LIMIT 1"
);

if ($res && $res->num_rows > 0) {
  $campaniaDestacada = $res->fetch_assoc();
}

// A dónde lleva el botón de "crear campaña"
$urlCrear = isset($_SESSION["dniadmin"])
  ? "admin/beneficios.php"
  : "formlogin.php";
?>
<!DOCTYPE html>
<html lang="es">

<?php include('head.php'); ?>

<body>

  <?php include('header.php'); ?>

  <!-- Index.php contiene la página Inicial de un Sitio Web-->

  <section>

    <div class="container">

      <!-- Campaña activa más reciente -->
      <div class="card bg-white border-secondary mt-5">
        <div class="card-body p-4 p-md-5">

          <?php if ($campaniaDestacada) {
            $imgCampania = url_imagen("campanias", $campaniaDestacada["imagen"]);
          ?>

            <h4 class="text-center mb-4" style="color: var(--color-primary-dark);">
              <i class="bi bi-megaphone"></i> Campaña activa
            </h4>

            <div class="row align-items-center g-4">

              <div class="col-md-6 text-center">
                <?php if ($imgCampania) { ?>
                  <img src="<?= h($imgCampania) ?>"
                    alt="<?= h($campaniaDestacada["nombre"]) ?>"
                    class="img-fluid rounded"
                    style="max-height: 340px; object-fit: cover;">
                <?php } else { ?>
                  <img src="imagenes/beneficio.jpg"
                    alt="Campaña sin imagen"
                    class="img-fluid rounded"
                    style="max-height: 340px; object-fit: cover;">
                <?php } ?>
              </div>

              <div class="col-md-6">
                <h3><?= h($campaniaDestacada["nombre"]) ?></h3>

                <p class="lead" style="white-space: pre-line;"><?= h($campaniaDestacada["descripcion"]) ?></p>

                <p class="mb-0">
                  <i class="bi bi-calendar-event"></i>
                  <strong>Finaliza el:</strong>
                  <?= h(fmt_fecha($campaniaDestacada["fecha_fin"])) ?>
                </p>
              </div>

            </div>

          <?php } else { ?>

            <div class="text-center py-4">
              <i class="bi bi-lightbulb" style="font-size: 3rem; color: var(--color-accent);"></i>

              <h4 class="mt-3">¿Tenés una buena iniciativa o causa que quieras apoyar?</h4>
              <p class="lead">¡Creá tu campaña de recaudación!</p>

              <a href="<?= h($urlCrear) ?>" class="btn btn-primary">
                <i class="bi bi-plus-circle"></i>
                Crear campaña de recaudación
              </a>
            </div>

          <?php } ?>

        </div>
      </div>

      <div class="card bg-white border-secondary mt-4 mb-5">
        <div class="text-center lead mt-4 mb-4">
          <h3><strong>Sistema de gestion de beneficios</strong></h3>
          <img src="imagenes/beneficio.jpg" class="img-fluid" alt="Imagen Beneficio">
        </div>
      </div>

    </div>

  </section>

  <?php include('footer.php'); ?>

  <script src="bootstrap/js/bootstrap.bundle.min.js"></script>

</body>

</html>
