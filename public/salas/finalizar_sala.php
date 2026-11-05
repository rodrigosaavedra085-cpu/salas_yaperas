<?php
// public/salas/finalizar_sala.php
// Devuelve a los jugadores al lobby de Discord (botón "Regresar al lobby").
// NO paga premios ni cierra la sala: eso solo lo hace el administrador al declarar ganador
// desde /admin/index.php. Antes este archivo cerraba la sala sin pagar y sin verificar nada.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

use App\Models\Sala;

requiere_login();

$uid     = (int) $_SESSION['usuario_id'];
$sala_id = (int) ($_POST['sala_id'] ?? 0);

if ($sala_id <= 0) {
    redirigir('/index.php');
}
$volver = '/salas/ver.php?id=' . $sala_id;
exigir_post_csrf($volver);

$modelo = new Sala($pdo);
$sala   = $modelo->obtenerPorId($sala_id);
if (!$sala) {
    redirigir_msg('/index.php', 'Sala no encontrada.');
}
if (!es_gestor_sala($pdo, $sala, $uid)) {
    redirigir_msg($volver, 'No tienes permisos para esto.');
}
if ($sala['estado'] !== 'en_juego') {
    redirigir_msg($volver, 'La sala no está en juego.');
}

$r = $modelo->regresarALobby($sala_id);
if (!$r['ok']) {
    redirigir_msg($volver, $r['error']);
}

$mensaje = 'Jugadores devueltos al lobby: ' . $r['movidos'] . '/' . $r['total'] . '.';
if ($r['fallos']) {
    $mensaje .= ' Sin mover: ' . implode('; ', $r['fallos']) . '.';
}
redirigir_msg($volver, $mensaje . ' Un administrador debe declarar al ganador para pagar los premios.');
