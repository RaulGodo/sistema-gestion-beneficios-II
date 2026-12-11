<?php
// Funciones comunes del sistema

// Escapa un valor para mostrarlo de forma segura en HTML (previene XSS)
function h($valor)
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

// Token CSRF para formularios POST que modifican datos
function csrf_token()
{
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION["csrf"])) {
        $_SESSION["csrf"] = bin2hex(random_bytes(32));
    }
    return $_SESSION["csrf"];
}

function csrf_campo()
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_valido()
{
    return isset($_POST["csrf"], $_SESSION["csrf"])
        && hash_equals($_SESSION["csrf"], $_POST["csrf"]);
}

// Registra un pago sobre una venta finalizada.
// Si se informa $idVendedor, la venta debe pertenecer a ese vendedor.
// Devuelve null si se registró correctamente, o un texto con el error.
function registrar_pago($conex, $idVenta, $monto, $idVendedor = null)
{
    if (!is_numeric($monto)) {
        return "El monto ingresado no es válido.";
    }

    $monto = round((float) $monto, 2);

    if ($monto <= 0) {
        return "El monto debe ser mayor que cero.";
    }

    $conex->begin_transaction();

    try {
        // Se bloquea la venta para que dos pagos simultáneos no superen la deuda
        $sql = "SELECT total FROM ventas WHERE id_venta = ? AND estado = 1";

        if ($idVendedor !== null) {
            $sql .= " AND usuarios_id_usuario = ?";
        }

        $sql .= " FOR UPDATE";

        $stmt = $conex->prepare($sql);

        if ($idVendedor !== null) {
            $stmt->bind_param("ii", $idVenta, $idVendedor);
        } else {
            $stmt->bind_param("i", $idVenta);
        }

        $stmt->execute();
        $venta = $stmt->get_result()->fetch_assoc();

        if (!$venta) {
            $conex->rollback();
            return "La venta no existe o todavía no fue finalizada.";
        }

        $stmt = $conex->prepare(
            "SELECT COALESCE(SUM(monto), 0) AS pagado FROM pagos WHERE ventas_id_venta = ?"
        );
        $stmt->bind_param("i", $idVenta);
        $stmt->execute();
        $pagado = (float) $stmt->get_result()->fetch_assoc()["pagado"];

        $deuda = round((float) $venta["total"] - $pagado, 2);

        if ($monto > $deuda) {
            $conex->rollback();
            return "El monto ingresado supera la deuda pendiente ($" .
                number_format($deuda, 2, ",", ".") . ").";
        }

        $stmt = $conex->prepare(
            "INSERT INTO pagos (fecha_pago, monto, ventas_id_venta) VALUES (CURDATE(), ?, ?)"
        );
        $stmt->bind_param("di", $monto, $idVenta);
        $stmt->execute();

        $conex->commit();

        return null;
    } catch (Throwable $e) {
        $conex->rollback();
        return "No se pudo registrar el pago.";
    }
}

/* ============================================================
   FORMATO
   ============================================================ */

function fmt_monto($valor)
{
    return "$" . number_format((float) $valor, 2, ",", ".");
}

function fmt_fecha($fecha)
{
    if (empty($fecha)) {
        return "-";
    }
    return date("d/m/Y", strtotime($fecha));
}

/* ============================================================
   IMÁGENES (campañas y fotos de perfil)
   En la base solo se guarda el nombre del archivo; el archivo
   queda en /uploads/<subcarpeta>/
   ============================================================ */

const UPLOADS_RUTA = __DIR__ . "/uploads";
const UPLOADS_URL = "/sistema_beneficios2/uploads";

// Sube y valida una imagen JPG/PNG.
// Devuelve ["archivo" => nombre|null, "error" => texto|null].
// Si no se eligió ningún archivo devuelve archivo=null y error=null.
function guardar_imagen($campo, $subcarpeta, $prefijo, $maxLado = 1200)
{
    if (!isset($_FILES[$campo]) || $_FILES[$campo]["error"] === UPLOAD_ERR_NO_FILE) {
        return ["archivo" => null, "error" => null];
    }

    $f = $_FILES[$campo];

    if ($f["error"] === UPLOAD_ERR_INI_SIZE || $f["error"] === UPLOAD_ERR_FORM_SIZE) {
        return ["archivo" => null, "error" => "La imagen supera el tamaño máximo permitido."];
    }

    if ($f["error"] !== UPLOAD_ERR_OK || !is_uploaded_file($f["tmp_name"])) {
        return ["archivo" => null, "error" => "No se pudo subir la imagen. Intentá nuevamente."];
    }

    if ($f["size"] > 2 * 1024 * 1024) {
        return ["archivo" => null, "error" => "La imagen no puede superar los 2 MB."];
    }

    // Se verifica el contenido real del archivo (no alcanza con la extensión)
    $info = @getimagesize($f["tmp_name"]);
    $tipo = $info ? $info[2] : null;

    if ($tipo !== IMAGETYPE_JPEG && $tipo !== IMAGETYPE_PNG) {
        return ["archivo" => null, "error" => "La imagen debe ser un archivo JPG o PNG."];
    }

    $carpeta = UPLOADS_RUTA . "/" . $subcarpeta;

    if (!is_dir($carpeta) && !mkdir($carpeta, 0755, true)) {
        return ["archivo" => null, "error" => "No se pudo crear la carpeta de imágenes."];
    }

    $nombre = $prefijo . "_" . bin2hex(random_bytes(8));
    $gd = function_exists("imagecreatefromjpeg") && function_exists("imagecreatefrompng");

    if ($gd) {
        // Se vuelve a generar la imagen como JPG: elimina cualquier contenido
        // extra del archivo original y la deja en un tamaño razonable.
        $origen = $tipo === IMAGETYPE_JPEG
            ? @imagecreatefromjpeg($f["tmp_name"])
            : @imagecreatefrompng($f["tmp_name"]);

        if (!$origen) {
            return ["archivo" => null, "error" => "La imagen está dañada o no se puede leer."];
        }

        $ancho = imagesx($origen);
        $alto = imagesy($origen);
        $escala = min(1, $maxLado / max($ancho, $alto));
        $nuevoAncho = max(1, (int) round($ancho * $escala));
        $nuevoAlto = max(1, (int) round($alto * $escala));

        $destino = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
        imagefill($destino, 0, 0, imagecolorallocate($destino, 255, 255, 255));
        imagecopyresampled($destino, $origen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);

        $nombre .= ".jpg";
        $guardada = imagejpeg($destino, $carpeta . "/" . $nombre, 85);

        imagedestroy($origen);
        imagedestroy($destino);
    } else {
        $nombre .= $tipo === IMAGETYPE_JPEG ? ".jpg" : ".png";
        $guardada = move_uploaded_file($f["tmp_name"], $carpeta . "/" . $nombre);
    }

    if (!$guardada) {
        return ["archivo" => null, "error" => "No se pudo guardar la imagen."];
    }

    return ["archivo" => $nombre, "error" => null];
}

function borrar_imagen($subcarpeta, $nombre)
{
    if (empty($nombre)) {
        return;
    }

    // basename evita salir de la carpeta de imágenes
    $ruta = UPLOADS_RUTA . "/" . $subcarpeta . "/" . basename($nombre);

    if (is_file($ruta)) {
        @unlink($ruta);
    }
}

function ruta_imagen($subcarpeta, $nombre)
{
    if (empty($nombre)) {
        return null;
    }

    $ruta = UPLOADS_RUTA . "/" . $subcarpeta . "/" . basename($nombre);

    return is_file($ruta) ? $ruta : null;
}

// URL pública de la imagen, o null si no existe el archivo
function url_imagen($subcarpeta, $nombre)
{
    return ruta_imagen($subcarpeta, $nombre)
        ? UPLOADS_URL . "/" . $subcarpeta . "/" . rawurlencode(basename($nombre))
        : null;
}

/* ============================================================
   CONSULTAS DE CAMPAÑAS (beneficios) Y VENDEDORES

   Criterios:
   - "Campaña activa" = beneficios.estado = 1
   - Solo se cuentan ventas finalizadas (ventas.estado = 1)
   - Monto vendido   = suma del total de las ventas
   - Monto recaudado = dinero efectivamente cobrado (tabla pagos)
   - Rendido         = rendiciones entregadas por el vendedor
   - Pendiente       = recaudado - rendido
   ============================================================ */

// Campañas con sus totales. $soloActivas filtra por estado = 1.
function consultar_campanias($conex, $soloActivas = true, $idBeneficio = null)
{
    $sql = "SELECT b.*,
              (SELECT COUNT(*)
                 FROM ventas v
                WHERE v.beneficios_id_beneficio = b.id_beneficio
                  AND v.estado = 1) AS cant_ventas,
              (SELECT COALESCE(SUM(d.cantidad), 0)
                 FROM detalle_venta d
                 INNER JOIN ventas v ON v.id_venta = d.ventas_id_venta
                WHERE v.beneficios_id_beneficio = b.id_beneficio
                  AND v.estado = 1) AS productos_vendidos,
              (SELECT COALESCE(SUM(v.total), 0)
                 FROM ventas v
                WHERE v.beneficios_id_beneficio = b.id_beneficio
                  AND v.estado = 1) AS total_vendido,
              (SELECT COALESCE(SUM(p.monto), 0)
                 FROM pagos p
                 INNER JOIN ventas v ON v.id_venta = p.ventas_id_venta
                WHERE v.beneficios_id_beneficio = b.id_beneficio
                  AND v.estado = 1) AS total_recaudado
            FROM beneficios b
            WHERE 1 = 1";

    if ($soloActivas) {
        $sql .= " AND b.estado = 1";
    }

    if ($idBeneficio !== null) {
        $sql .= " AND b.id_beneficio = " . (int) $idBeneficio;
    }

    $sql .= " ORDER BY b.id_beneficio DESC";

    $filas = [];
    $res = $conex->query($sql);

    while ($f = $res->fetch_assoc()) {
        $filas[] = $f;
    }

    return $filas;
}

// Una campaña por id (con totales) o null
function consultar_campania($conex, $idBeneficio, $soloActivas = false)
{
    $r = consultar_campanias($conex, $soloActivas, $idBeneficio);
    return $r ? $r[0] : null;
}

// Vendedores de una campaña: los asignados y los que tienen ventas en ella
function consultar_vendedores_campania($conex, $idBeneficio)
{
    $id = (int) $idBeneficio;

    $sql = "SELECT u.id_usuario, u.nombre, u.apellido, u.dni,
              (SELECT COUNT(*)
                 FROM ventas v
                WHERE v.usuarios_id_usuario = u.id_usuario
                  AND v.beneficios_id_beneficio = $id
                  AND v.estado = 1) AS cant_ventas,
              (SELECT COALESCE(SUM(d.cantidad), 0)
                 FROM detalle_venta d
                 INNER JOIN ventas v ON v.id_venta = d.ventas_id_venta
                WHERE v.usuarios_id_usuario = u.id_usuario
                  AND v.beneficios_id_beneficio = $id
                  AND v.estado = 1) AS productos_vendidos,
              (SELECT COALESCE(SUM(v.total), 0)
                 FROM ventas v
                WHERE v.usuarios_id_usuario = u.id_usuario
                  AND v.beneficios_id_beneficio = $id
                  AND v.estado = 1) AS total_vendido,
              (SELECT COALESCE(SUM(p.monto), 0)
                 FROM pagos p
                 INNER JOIN ventas v ON v.id_venta = p.ventas_id_venta
                WHERE v.usuarios_id_usuario = u.id_usuario
                  AND v.beneficios_id_beneficio = $id
                  AND v.estado = 1) AS recaudado,
              (SELECT COALESCE(SUM(r.monto_rendido), 0)
                 FROM rendiciones r
                WHERE r.usuarios_id_usuario = u.id_usuario
                  AND r.beneficios_id_beneficio = $id) AS rendido
            FROM usuarios u
            WHERE u.rol = 'vendedor'
              AND (u.id_usuario IN (SELECT bu.usuarios_id_usuario
                                      FROM beneficios_has_usuarios bu
                                     WHERE bu.beneficios_id_beneficio = $id)
                   OR u.id_usuario IN (SELECT v.usuarios_id_usuario
                                         FROM ventas v
                                        WHERE v.beneficios_id_beneficio = $id
                                          AND v.estado = 1))
            ORDER BY u.apellido, u.nombre";

    $filas = [];
    $res = $conex->query($sql);

    while ($f = $res->fetch_assoc()) {
        $f["pendiente"] = round((float) $f["recaudado"] - (float) $f["rendido"], 2);
        $filas[] = $f;
    }

    return $filas;
}

// Productos de una campaña: stock inicial, cantidad vendida y stock actual
function consultar_productos_campania($conex, $idBeneficio)
{
    $id = (int) $idBeneficio;

    $sql = "SELECT p.id_producto, p.nombre, p.descripcion, p.precio,
                   p.stock_inicial, p.stock_actual,
                   (SELECT COALESCE(SUM(d.cantidad), 0)
                      FROM detalle_venta d
                      INNER JOIN ventas v ON v.id_venta = d.ventas_id_venta
                     WHERE d.productos_id_producto = p.id_producto
                       AND v.estado = 1) AS cantidad_vendida
            FROM productos p
            WHERE p.beneficios_id_beneficio = $id
            ORDER BY p.nombre";

    $filas = [];
    $res = $conex->query($sql);

    while ($f = $res->fetch_assoc()) {
        $filas[] = $f;
    }

    return $filas;
}

// Historial de campañas de un vendedor (asignadas o con ventas suyas).
// $filtros: estado ("activa"|"finalizada"|""), buscar, desde, hasta (por fecha de inicio)
function consultar_historial_vendedor($conex, $idVendedor, $filtros = [])
{
    $idV = (int) $idVendedor;

    $sql = "SELECT b.id_beneficio, b.nombre, b.fecha_inicio, b.fecha_fin, b.estado,
              (SELECT COALESCE(SUM(d.cantidad), 0)
                 FROM detalle_venta d
                 INNER JOIN ventas v ON v.id_venta = d.ventas_id_venta
                WHERE v.usuarios_id_usuario = $idV
                  AND v.beneficios_id_beneficio = b.id_beneficio
                  AND v.estado = 1) AS productos_vendidos,
              (SELECT COALESCE(SUM(v.total), 0)
                 FROM ventas v
                WHERE v.usuarios_id_usuario = $idV
                  AND v.beneficios_id_beneficio = b.id_beneficio
                  AND v.estado = 1) AS total_vendido,
              (SELECT COALESCE(SUM(p.monto), 0)
                 FROM pagos p
                 INNER JOIN ventas v ON v.id_venta = p.ventas_id_venta
                WHERE v.usuarios_id_usuario = $idV
                  AND v.beneficios_id_beneficio = b.id_beneficio
                  AND v.estado = 1) AS recaudado
            FROM beneficios b
            WHERE (b.id_beneficio IN (SELECT bu.beneficios_id_beneficio
                                        FROM beneficios_has_usuarios bu
                                       WHERE bu.usuarios_id_usuario = $idV)
                   OR b.id_beneficio IN (SELECT v.beneficios_id_beneficio
                                           FROM ventas v
                                          WHERE v.usuarios_id_usuario = $idV
                                            AND v.estado = 1))";

    $tipos = "";
    $valores = [];

    if (($filtros["estado"] ?? "") === "activa") {
        $sql .= " AND b.estado = 1";
    } elseif (($filtros["estado"] ?? "") === "finalizada") {
        $sql .= " AND b.estado = 0";
    }

    if (($filtros["buscar"] ?? "") !== "") {
        $sql .= " AND b.nombre LIKE ?";
        $tipos .= "s";
        $valores[] = "%" . $filtros["buscar"] . "%";
    }

    if (($filtros["desde"] ?? "") !== "") {
        $sql .= " AND b.fecha_inicio >= ?";
        $tipos .= "s";
        $valores[] = $filtros["desde"];
    }

    if (($filtros["hasta"] ?? "") !== "") {
        $sql .= " AND b.fecha_inicio <= ?";
        $tipos .= "s";
        $valores[] = $filtros["hasta"];
    }

    $sql .= " ORDER BY b.estado DESC, b.fecha_inicio DESC, b.id_beneficio DESC";

    $stmt = $conex->prepare($sql);

    if ($valores) {
        $stmt->bind_param($tipos, ...$valores);
    }

    $stmt->execute();
    $res = $stmt->get_result();

    $filas = [];

    while ($f = $res->fetch_assoc()) {
        $filas[] = $f;
    }

    return $filas;
}

// Rendición pendiente de un vendedor en una campaña (cobrado - rendido)
function pendiente_rendicion($conex, $idVendedor, $idBeneficio)
{
    $stmt = $conex->prepare(
        "SELECT COALESCE(SUM(p.monto), 0) AS total
         FROM pagos p
         INNER JOIN ventas v ON v.id_venta = p.ventas_id_venta
         WHERE v.usuarios_id_usuario = ?
           AND v.beneficios_id_beneficio = ?
           AND v.estado = 1"
    );
    $stmt->bind_param("ii", $idVendedor, $idBeneficio);
    $stmt->execute();
    $cobrado = (float) $stmt->get_result()->fetch_assoc()["total"];

    $stmt = $conex->prepare(
        "SELECT COALESCE(SUM(monto_rendido), 0) AS total
         FROM rendiciones
         WHERE usuarios_id_usuario = ?
           AND beneficios_id_beneficio = ?"
    );
    $stmt->bind_param("ii", $idVendedor, $idBeneficio);
    $stmt->execute();
    $rendido = (float) $stmt->get_result()->fetch_assoc()["total"];

    return round($cobrado - $rendido, 2);
}
