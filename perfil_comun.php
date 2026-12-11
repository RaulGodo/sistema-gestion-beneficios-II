<?php
// Pantalla "Mi perfil" compartida por administrador y vendedor.
// La incluyen admin/mi_perfil.php y vendedor/mi_perfil.php, que ya
// validaron la sesión y definieron $rolPerfil, $claveDni y $urlVolver.

require_once __DIR__ . "/conexion.php";

$idUsuario = (int) $_SESSION["id_usuario"];

$stmt = $conex->prepare("SELECT * FROM usuarios WHERE id_usuario = ? AND rol = ?");
$stmt->bind_param("is", $idUsuario, $rolPerfil);
$stmt->execute();
$usuario = $stmt->get_result()->fetch_assoc();

if (!$usuario) {
    header("Location: ../salir.php");
    exit();
}

$errores = [];
$ok = isset($_GET["ok"]);
$datos = [
    "nombre" => $usuario["nombre"],
    "apellido" => $usuario["apellido"],
    "dni" => $usuario["dni"],
    "telefono" => $usuario["telefono"],
    "email" => $usuario["email"],
];

if (isset($_POST["guardar"])) {

    foreach ($datos as $campo => $valor) {
        $datos[$campo] = trim($_POST[$campo] ?? "");
    }

    $claveActual = $_POST["clave_actual"] ?? "";
    $claveNueva = $_POST["clave_nueva"] ?? "";
    $claveNueva2 = $_POST["clave_nueva2"] ?? "";
    $quitarFoto = isset($_POST["quitar_foto"]);

    if (!csrf_valido()) {
        $errores[] = "La sesión del formulario expiró. Intentá nuevamente.";
    }

    if ($datos["nombre"] === "" || $datos["apellido"] === "") {
        $errores[] = "El nombre y el apellido son obligatorios.";
    }

    if (!preg_match('/^\d{7,9}$/', $datos["dni"])) {
        $errores[] = "El DNI debe tener entre 7 y 9 números, sin puntos.";
    }

    if ($datos["telefono"] === "") {
        $errores[] = "El teléfono es obligatorio.";
    }

    if (!filter_var($datos["email"], FILTER_VALIDATE_EMAIL)) {
        $errores[] = "Ingresá un email válido.";
    }

    // El DNI no puede pertenecer a otro usuario
    if (empty($errores)) {
        $stmt = $conex->prepare("SELECT id_usuario FROM usuarios WHERE dni = ? AND id_usuario <> ?");
        $stmt->bind_param("si", $datos["dni"], $idUsuario);
        $stmt->execute();

        if ($stmt->get_result()->num_rows > 0) {
            $errores[] = "Ya existe otro usuario con ese DNI.";
        }
    }

    // Cambio de contraseña (opcional): exige la clave actual
    $nuevoHash = null;

    if ($claveNueva !== "" || $claveNueva2 !== "" || $claveActual !== "") {

        if (!password_verify($claveActual, $usuario["password"])) {
            $errores[] = "La clave actual no es correcta.";
        }

        if (strlen($claveNueva) < 6) {
            $errores[] = "La nueva clave debe tener al menos 6 caracteres.";
        }

        if ($claveNueva !== $claveNueva2) {
            $errores[] = "Las claves nuevas no coinciden.";
        }

        if (empty($errores)) {
            $nuevoHash = password_hash($claveNueva, PASSWORD_DEFAULT);
        }
    }

    // Foto de perfil
    $fotoNueva = null;

    if (empty($errores)) {
        $subida = guardar_imagen("foto", "perfiles", "perfil", 400);

        if ($subida["error"] !== null) {
            $errores[] = $subida["error"];
        } else {
            $fotoNueva = $subida["archivo"];
        }
    }

    if (empty($errores)) {

        $fotoFinal = $usuario["foto"];

        if ($fotoNueva !== null) {
            $fotoFinal = $fotoNueva;
        } elseif ($quitarFoto) {
            $fotoFinal = null;
        }

        $hashFinal = $nuevoHash ?? $usuario["password"];

        $stmt = $conex->prepare(
            "UPDATE usuarios
             SET nombre = ?, apellido = ?, dni = ?, telefono = ?, email = ?, password = ?, foto = ?
             WHERE id_usuario = ?"
        );
        $stmt->bind_param(
            "sssssssi",
            $datos["nombre"],
            $datos["apellido"],
            $datos["dni"],
            $datos["telefono"],
            $datos["email"],
            $hashFinal,
            $fotoFinal,
            $idUsuario
        );

        if ($stmt->execute()) {

            // Se elimina la foto anterior si fue reemplazada o quitada
            if ($fotoFinal !== $usuario["foto"]) {
                borrar_imagen("perfiles", $usuario["foto"]);
            }

            // La sesión se mantiene al día con los nuevos datos
            $_SESSION["nombrecompleto"] = $datos["nombre"] . " " . $datos["apellido"];
            $_SESSION[$claveDni] = $datos["dni"];
            $_SESSION["foto"] = $fotoFinal;

            header("Location: mi_perfil.php?ok=1");
            exit();
        }

        borrar_imagen("perfiles", $fotoNueva);
        $errores[] = "No se pudieron guardar los cambios. Intentá nuevamente.";
    } else {
        // Si hubo error la foto subida no debe quedar huérfana
        if (!empty($fotoNueva)) {
            borrar_imagen("perfiles", $fotoNueva);
        }
    }
}

$fotoActual = url_imagen("perfiles", $usuario["foto"]);
?>
<!DOCTYPE html>
<html lang="es">

<?php include(__DIR__ . '/head.php'); ?>

<body>
    <?php include(__DIR__ . '/header.php'); ?>

    <div class="container col-lg-8 mt-4 mb-5">

        <div class="page-header">
            <i class="bi bi-person-gear"></i>
            <h2>Mi Perfil</h2>
            <p>Actualizá tus datos personales, tu clave y tu foto</p>
        </div>

        <?php if ($ok) { ?>
            <div class="alert alert-success">Tus datos se actualizaron correctamente.</div>
        <?php } ?>

        <?php if (!empty($errores)) { ?>
            <div class="alert alert-danger">
                <ul class="mb-0">
                    <?php foreach ($errores as $e) { ?>
                        <li><?= h($e) ?></li>
                    <?php } ?>
                </ul>
            </div>
        <?php } ?>

        <div class="card p-4 p-md-5">

            <form method="post" enctype="multipart/form-data">

                <?= csrf_campo() ?>

                <div class="text-center mb-4">
                    <?php if ($fotoActual) { ?>
                        <img src="<?= h($fotoActual) ?>" alt="Foto de perfil"
                            style="width:130px;height:130px;object-fit:cover;border-radius:50%;border:3px solid var(--color-primary-light);">
                    <?php } else { ?>
                        <i class="bi bi-person-circle" style="font-size:7rem;color:var(--color-primary);"></i>
                    <?php } ?>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="foto">Foto de perfil (JPG o PNG, hasta 2 MB)</label>
                    <input type="file" name="foto" id="foto" class="form-control" accept="image/jpeg,image/png">

                    <?php if ($fotoActual) { ?>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" name="quitar_foto" id="quitar_foto">
                            <label class="form-check-label" for="quitar_foto">Quitar mi foto actual</label>
                        </div>
                    <?php } ?>
                </div>

                <hr>

                <div class="row g-3">

                    <div class="col-md-6">
                        <label class="form-label" for="nombre">Nombre</label>
                        <input type="text" name="nombre" id="nombre" class="form-control"
                            value="<?= h($datos["nombre"]) ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="apellido">Apellido</label>
                        <input type="text" name="apellido" id="apellido" class="form-control"
                            value="<?= h($datos["apellido"]) ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="dni">DNI</label>
                        <input type="text" name="dni" id="dni" class="form-control"
                            value="<?= h($datos["dni"]) ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="telefono">Teléfono</label>
                        <input type="text" name="telefono" id="telefono" class="form-control"
                            value="<?= h($datos["telefono"]) ?>" required>
                    </div>

                    <div class="col-12">
                        <label class="form-label" for="email">Email</label>
                        <input type="email" name="email" id="email" class="form-control"
                            value="<?= h($datos["email"]) ?>" required>
                    </div>

                </div>

                <hr class="my-4">

                <h5>Cambiar contraseña</h5>
                <p class="text-muted small">Dejá estos campos vacíos si no querés cambiarla.</p>

                <div class="row g-3">

                    <div class="col-md-4">
                        <label class="form-label" for="clave_actual">Clave actual</label>
                        <input type="password" name="clave_actual" id="clave_actual"
                            class="form-control" autocomplete="current-password">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label" for="clave_nueva">Nueva clave</label>
                        <input type="password" name="clave_nueva" id="clave_nueva"
                            class="form-control" autocomplete="new-password">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label" for="clave_nueva2">Repetir nueva clave</label>
                        <input type="password" name="clave_nueva2" id="clave_nueva2"
                            class="form-control" autocomplete="new-password">
                    </div>

                </div>

                <div class="mt-4 text-center">
                    <button type="submit" name="guardar" class="btn btn-primary px-5">
                        <i class="bi bi-check-circle"></i> Guardar cambios
                    </button>
                    <a href="<?= h($urlVolver) ?>" class="btn btn-secondary">Volver</a>
                </div>

            </form>

        </div>

    </div>

    <?php include(__DIR__ . '/footer.php'); ?>
    <script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
</body>

</html>
