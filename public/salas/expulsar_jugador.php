<?php
// public/salas/expulsar_jugador.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

requiere_login();

$uid      = (int) $_SESSION['usuario_id'];
$sala_id  = (int) ($_POST['sala_id'] ?? 0);
$objetivo = (int) ($_POST['usuario_id'] ?? 0);

if ($sala_id <= 0 || $objetivo <= 0) {
    redirigir('/index.php');
}
$volver = '/salas/ver.php?id=' . $sala_id;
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
        throw new RuntimeException('No tienes permisos para expulsar usuarios.');
    }
    if (!in_array($sala['estado'], ['esperando', 'llena'], true)) {
        throw new RuntimeException('No se puede expulsar con la sala ya iniciada o cerrada.');
    }
    if ((int) $sala['creador_id'] === $objetivo) {
        throw new RuntimeException('No puedes expulsar al creador de la sala. Elimina la sala si quieres cerrarla.');
    }

    // El jugador DEBE estar realmente en la sala; si no, no hay nada que reembolsar
    $stmt = $pdo->prepare('SELECT pago_saldo, pago_bono FROM sala_jugadores WHERE sala_id = ? AND usuario_id = ? FOR UPDATE');
    $stmt->execute([$sala_id, $objetivo]);
    $pago = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$pago) {
        throw new RuntimeException('Ese jugador no está en la sala.');
    }

    $stmt = $pdo->prepare('DELETE FROM sala_jugadores WHERE sala_id = ? AND usuario_id = ?');
    $stmt->execute([$sala_id, $objetivo]);
    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException('Ese jugador no está en la sala.');
    }

    reembolsar_entrada($pdo, $objetivo, $pago, 'Reembolso por expulsión, sala #' . $sala_id);

    $pdo->commit();
    redirigir_msg($volver, ((float) $pago['pago_saldo'] + (float) $pago['pago_bono'] > 0) ? 'Jugador expulsado y apuesta reembolsada.' : 'Jugador expulsado de la sala.');
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg($volver, $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg($volver, 'Error al expulsar al usuario. No se cambió nada.');
}
