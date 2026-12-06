<?php
// public/salas/eliminar_sala.php
// Cancela la sala y reembolsa a TODOS los inscritos (titulares y reservas).
// El creador solo puede hacerlo antes de iniciar. Un admin puede cancelar una sala en juego.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

requiere_login();

$uid     = (int) $_SESSION['usuario_id'];
$sala_id = (int) ($_POST['sala_id'] ?? 0);

if ($sala_id <= 0) {
    redirigir('/index.php');
}
$volver   = '/salas/ver.php?id=' . $sala_id;
$desde_panel = (($_POST['desde'] ?? '') === 'admin');
$destino_ok  = $desde_panel ? '/admin/index.php' : '/index.php';
if ($desde_panel) {
    $volver = '/admin/index.php';
}
$estaba_en_juego = false;
exigir_post_csrf($volver);

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT * FROM salas WHERE id = ? FOR UPDATE');
    $stmt->execute([$sala_id]);
    $sala = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$sala) {
        throw new RuntimeException('Sala no encontrada.');
    }
    if (!es_gestor_sala($pdo, $sala, $uid)) {
        throw new RuntimeException('No tienes permisos para eliminar esta sala.');
    }

    // Finalizada o cancelada: ya se pagó o ya se reembolsó, no se puede repetir
    if (!in_array($sala['estado'], ['esperando', 'llena', 'draft', 'en_juego'], true)) {
        throw new RuntimeException('Esta sala ya está cerrada.');
    }

    if (in_array($sala['estado'], ['draft', 'en_juego'], true)) {
        $stmt = $pdo->prepare('SELECT rol FROM usuarios WHERE id = ?');
        $stmt->execute([$uid]);
        if (!in_array($stmt->fetchColumn(), ['admin', 'mod'], true)) {
            throw new RuntimeException('La partida ya inició: solo un admin o mod puede cancelarla.');
        }
        $estaba_en_juego = ($sala['estado'] === 'en_juego');
    }

    // Cada jugador recupera exactamente lo que pagó, en la moneda en que lo pagó
    $stmt = $pdo->prepare('SELECT usuario_id, pago_saldo, pago_bono FROM sala_jugadores WHERE sala_id = ? ORDER BY id ASC FOR UPDATE');
    $stmt->execute([$sala_id]);
    $jugadores = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Si estaba en juego, anotar a quién hay que devolver al lobby de Discord (antes de borrar la lista)
    $para_lobby = [];
    if ($estaba_en_juego) {
        $q = $pdo->prepare("SELECT u.discord_id FROM sala_jugadores sj JOIN usuarios u ON u.id = sj.usuario_id
                            WHERE sj.sala_id = ? AND sj.tipo_slot = 'titular' AND u.discord_id IS NOT NULL AND u.discord_id <> ''");
        $q->execute([$sala_id]);
        $para_lobby = $q->fetchAll(PDO::FETCH_COLUMN);
    }

    foreach ($jugadores as $j) {
        reembolsar_entrada($pdo, (int) $j['usuario_id'], $j, 'Reembolso por sala cancelada #' . $sala_id);
    }

    $pdo->prepare('DELETE FROM sala_jugadores WHERE sala_id = ?')->execute([$sala_id]);
    $pdo->prepare("UPDATE salas SET estado = 'cancelada', canales_par = NULL WHERE id = ?")->execute([$sala_id]);

    $pdo->commit();

    // Fuera de la transacción: si Discord falla, los reembolsos ya quedaron bien
    if ($estaba_en_juego && $para_lobby) {
        $discord = new App\Services\DiscordService();
        if ($discord->configurado() && defined('DISCORD_CHANNEL_LOBBY') && DISCORD_CHANNEL_LOBBY !== '') {
            foreach ($para_lobby as $discord_id) {
                $discord->moverUsuarioACanal($discord_id, DISCORD_CHANNEL_LOBBY);
            }
        }
    }
    redirigir_msg($destino_ok, 'Sala #' . $sala_id . ' cancelada y reembolsos procesados correctamente.');
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg($volver, $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg($volver, 'Error al eliminar la sala. No se cambió nada.');
}
