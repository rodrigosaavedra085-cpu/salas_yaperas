<?php
// public/salas/estado.php
// Devuelve la "huella" de la sala. La página de la sala la consulta cada pocos segundos
// y se recarga sola cuando cambia algo (alguien confirmó listo, eligió en el draft, etc.).
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/veto_mapas.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$sala_id = (int) ($_GET['id'] ?? 0);
if ($sala_id <= 0) {
    echo json_encode(['firma' => '']);
    exit;
}

try {
    veto_procesar_timeout($pdo, $sala_id);   // CS2: si se acabó el tiempo de un ban, se banea al azar
    echo json_encode(['firma' => sala_firma($pdo, $sala_id)]);
} catch (Throwable $e) {
    echo json_encode(['firma' => '']);
}
