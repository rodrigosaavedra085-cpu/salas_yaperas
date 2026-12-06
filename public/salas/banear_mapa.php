<?php
// public/salas/banear_mapa.php
// El capitán al que le toca (o un admin/mod por él) banea un mapa durante el veto.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/veto_mapas.php';

requiere_login();

$uid     = (int) $_SESSION['usuario_id'];
$sala_id = (int) ($_POST['sala_id'] ?? 0);
$mapa    = (string) ($_POST['mapa'] ?? '');

if ($sala_id <= 0) {
    redirigir('/index.php');
}
$volver = '/salas/ver.php?id=' . $sala_id;
exigir_post_csrf($volver);

try {
    veto_procesar_timeout($pdo, $sala_id);   // si el turno ya venció, se resuelve primero
    $msg = veto_aplicar_ban($pdo, $sala_id, $mapa, $uid);
    redirigir_msg($volver, $msg);
} catch (RuntimeException $e) {
    redirigir_msg($volver, $e->getMessage());
} catch (Throwable $e) {
    redirigir_msg($volver, 'No se pudo banear el mapa. ¿Ejecutaste migracion_veto_mapas.sql?');
}
