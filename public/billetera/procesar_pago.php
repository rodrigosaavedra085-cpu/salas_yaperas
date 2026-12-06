<?php
require_once '../../config/config.php';
require_once '../../config/database.php';
require_once '../../includes/helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../auth/login.php');
    exit;
}

if (!csrf_valido()) {
    header('Location: recargar.php?msg=' . urlencode('Sesión expirada. Inténtalo de nuevo.') . '&type=danger');
    exit;
}

$usuario_id = (int) $_SESSION['usuario_id'];
$recarga_id = isset($_POST['recarga_id']) ? intval($_POST['recarga_id']) : 0;
$codigo_operacion = isset($_POST['codigo_operacion']) ? mb_substr(trim($_POST['codigo_operacion']), 0, 100) : '';

if ($recarga_id <= 0 || empty($codigo_operacion) || !isset($_FILES['voucher'])) {
    $msg = urlencode("Por favor, completa todos los campos obligatorios.");
    header("Location: recargar.php?msg=$msg&type=danger");
    exit;
}

// 1. Verificar que la orden exista, pertenezca al usuario y esté pendiente[cite: 9]
$stmt_orden = $pdo->prepare("SELECT id FROM recargas WHERE id = ? AND usuario_id = ? AND estado = 'pendiente'");
$stmt_orden->execute([$recarga_id, $usuario_id]);
if (!$stmt_orden->fetch()) {
    $msg = urlencode("La orden de pago no es válida, ya fue procesada o ha expirado.");
    header("Location: recargar.php?msg=$msg&type=danger");
    exit;
}

// 2. Verificar si el código de operación ya fue registrado antes en otra recarga (evita duplicados/fraude)[cite: 9]
$stmt_check_code = $pdo->prepare("SELECT id FROM recargas WHERE codigo_operacion = ? AND id != ?");
$stmt_check_code->execute([$codigo_operacion, $recarga_id]);
if ($stmt_check_code->fetch()) {
    $msg = urlencode("Este código de operación ya ha sido registrado anteriormente. Usa uno válido.");
    header("Location: pagar_qr.php?id=$recarga_id&msg=$msg&type=danger");
    exit;
}

$archivo = $_FILES['voucher'];

if ($archivo['error'] !== UPLOAD_ERR_OK) {
    $msg = urlencode("Error al subir el archivo del voucher.");
    header("Location: pagar_qr.php?id=$recarga_id&msg=$msg&type=danger");
    exit;
}

// Validar extensión[cite: 9]
$extension = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));
$permitidos = ['jpg', 'jpeg', 'png', 'webp'];

if (!in_array($extension, $permitidos)) {
    $msg = urlencode("Formato no permitido. Solo se aceptan imágenes JPG, PNG y WEBP.");
    header("Location: pagar_qr.php?id=$recarga_id&msg=$msg&type=danger");
    exit;
}

// Máximo 5 MB y debe ser una imagen de verdad (no solo tener extensión de imagen)
$info_img = ($archivo['size'] <= 5 * 1024 * 1024) ? @getimagesize($archivo['tmp_name']) : false;
if ($info_img === false || !in_array($info_img[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
    $msg = urlencode("El archivo debe ser una imagen JPG, PNG o WEBP de hasta 5 MB.");
    header("Location: pagar_qr.php?id=$recarga_id&msg=$msg&type=danger");
    exit;
}

// Nombre único e impredecible
$nombre_imagen = 'voucher_' . $usuario_id . '_' . bin2hex(random_bytes(8)) . '.' . $extension;

// RUTA ACTUALIZADA: Apunta a la carpeta uploads en la raíz del proyecto (fuera de public)
$directorio_destino = __DIR__ . '/../../uploads/vouchers/';

// Crear el directorio si no existe por seguridad[cite: 9]
if (!is_dir($directorio_destino)) {
    mkdir($directorio_destino, 0755, true);
}

$ruta_completa = $directorio_destino . $nombre_imagen;

if (move_uploaded_file($archivo['tmp_name'], $ruta_completa)) {
    try {
        // Actualizar la orden existente con el código de operación y la imagen del voucher[cite: 9]
        $stmt = $pdo->prepare("UPDATE recargas SET codigo_operacion = ?, voucher_imagen = ?, estado = 'pendiente' WHERE id = ? AND usuario_id = ?");
        $stmt->execute([$codigo_operacion, $nombre_imagen, $recarga_id, $usuario_id]);

        $msg = urlencode("¡Comprobante enviado con éxito! El administrador verificará tu pago en breve.");
        header("Location: recargar.php?msg=$msg&type=success");
        exit;
    } catch (PDOException $e) {
        @unlink($ruta_completa);
        $msg = urlencode(((int) ($e->errorInfo[1] ?? 0) === 1062)
            ? "Este código de operación ya ha sido registrado anteriormente. Usa uno válido."
            : "Error en la base de datos al guardar la solicitud.");
        header("Location: pagar_qr.php?id=$recarga_id&msg=$msg&type=danger");
        exit;
    }
} else {
    $msg = urlencode("Ocurrió un error al guardar la imagen en el servidor.");
    header("Location: pagar_qr.php?id=$recarga_id&msg=$msg&type=danger");
    exit;
}