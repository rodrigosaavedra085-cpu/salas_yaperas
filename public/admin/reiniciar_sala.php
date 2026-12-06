<?php
// public/admin/reiniciar_sala.php
// Reinicia una sala EN DRAFT o EN JUEGO: vuelve a "esperando" con los mismos jugadores y SIN tocar dinero.
// Todos deberán confirmar "listo" otra vez y se repite el draft.
// Sirve cuando la partida se cayó o hay que volver a empezar. Libera el par de canales de Discord
// y devuelve a los jugadores al lobby. Después se puede iniciar de nuevo.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/veto_mapas.php';

use App\Models\Sala;

requiere_staff($pdo);
exigir_post_csrf('/admin/index.php');

$sala_id = (int) ($_POST['sala_id'] ?? 0);
if ($sala_id <= 0) {
    redirigir_msg('/admin/index.php', 'Sala no válida.');
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT estado FROM salas WHERE id = ? FOR UPDATE');
    $stmt->execute([$sala_id]);
    $estado = $stmt->fetchColumn();

    if (!in_array($estado, ['draft', 'en_juego'], true)) {
        throw new RuntimeException('Solo se puede reiniciar una sala que está en draft o en juego.');
    }

    $pdo->prepare("UPDATE salas SET estado = 'esperando', canales_par = NULL, ganador = NULL, draft_turno = NULL WHERE id = ?")
        ->execute([$sala_id]);
    $pdo->prepare('UPDATE sala_jugadores SET listo = 0, draft_equipo = NULL, draft_orden = NULL WHERE sala_id = ?')
        ->execute([$sala_id]);
    veto_reiniciar($pdo, $sala_id);   // CS2: borra el veto de mapas

    $pdo->commit();
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg('/admin/index.php', $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg('/admin/index.php', 'No se pudo reiniciar la sala.');
}

if ($estado === 'en_juego') {
    (new Sala($pdo))->regresarALobby($sala_id);
}

redirigir_msg('/admin/index.php', 'Sala #' . $sala_id . ' reiniciada: vuelve a "esperando" con los mismos jugadores. Nadie perdió dinero.');
