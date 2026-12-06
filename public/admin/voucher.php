<?php
// public/admin/voucher.php
// Muestra un comprobante de pago. Los vouchers están en /uploads (fuera de public),
// así que solo un administrador puede verlos a través de este archivo.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

requiere_admin($pdo);

$archivo = basename((string) ($_GET['f'] ?? ''));

// Solo nombres con el formato que genera procesar_pago.php
if (!preg_match('/^voucher_\d+_(?:\d+|[a-f0-9]{16})\.(jpg|jpeg|png|webp)$/', $archivo, $m)) {
    http_response_code(404);
    exit('Archivo no válido.');
}

$ruta = __DIR__ . '/../../uploads/vouchers/' . $archivo;
if (!is_file($ruta)) {
    http_response_code(404);
    exit('El comprobante no existe.');
}

$tipos = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
header('Content-Type: ' . $tipos[$m[1]]);
header('Content-Length: ' . filesize($ruta));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
readfile($ruta);
