<?php
// public/salas/iniciar_sala.php
// accion=iniciar -> inicia la partida y mueve a los jugadores en Discord
// accion=mover   -> reintenta mover a quienes no estaban conectados a voz
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/veto_mapas.php';

use App\Models\Sala;

requiere_login();

$uid     = (int) $_SESSION['usuario_id'];
$sala_id = (int) ($_POST['sala_id'] ?? 0);
$accion  = (($_POST['accion'] ?? 'iniciar') === 'mover') ? 'mover' : 'iniciar';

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
    redirigir_msg($volver, 'Solo el creador de la sala o un admin puede hacer esto.');
}

// Titulares necesarios para iniciar (se puede bajar para pruebas con SALA_MINIMO_JUGADORES en config.php)
$minimo = defined('SALA_MINIMO_JUGADORES') ? (int) SALA_MINIMO_JUGADORES : jugadores_por_sala($sala);

$prefijo = '';
if ($accion === 'iniciar') {
    // Sin draft (equipos por orden de llegada) solo lo puede hacer el personal; el organizador
    // inicia después de terminar el draft de capitanes.
    if (in_array($sala['estado'], ['esperando', 'llena'], true) && !in_array(rol_actual($pdo), ['admin', 'mod'], true)) {
        redirigir_msg($volver, 'Primero hay que hacer el draft: pulsa «Iniciar draft».');
    }
    // CS2: no se puede empezar hasta que el veto de mapas haya definido el mapa
    if (($sala['juego'] ?? '') === 'csgo' && veto_instalado($sala) && $sala['estado'] === 'draft' && empty($sala['mapa']) && !empty($sala['veto_limite'])) {
        redirigir_msg($volver, 'Falta terminar el veto de mapas: los capitanes deben banear hasta que quede uno.');
    }
    $r = $modelo->iniciarPartida($sala_id, $minimo);
    if (!$r['ok']) {
        redirigir_msg($volver, $r['mensaje']);
    }
    $prefijo = '¡Partida iniciada! Canales RADIANT ' . $r['par'] . ' y DIRE ' . $r['par'] . '. ';
}

$mov = $modelo->moverJugadoresDeSala($sala_id);
if (!$mov['ok']) {
    redirigir_msg($volver, $prefijo . $mov['error']);
}

$mensaje = $prefijo . 'Movidos a Discord: ' . $mov['movidos'] . '/' . $mov['total'] . '.';
if ($mov['fallos']) {
    $mensaje .= ' Sin mover: ' . implode('; ', $mov['fallos']) . '. Cuando estén en un canal de voz, pulsa «Mover de nuevo a Discord».';
}
redirigir_msg($volver, $mensaje);
