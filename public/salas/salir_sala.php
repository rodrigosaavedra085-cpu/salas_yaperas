<?php
// public/salas/salir_sala.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

requiere_login();

$uid     = (int) $_SESSION['usuario_id'];
$sala_id = (int) ($_POST['sala_id'] ?? 0);

if ($sala_id <= 0) {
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
    // Una vez iniciada la partida ya no se puede salir con reembolso
    if (!in_array($sala['estado'], ['esperando', 'llena'], true)) {
        throw new RuntimeException('No puedes salir: la partida ya inició o la sala está cerrada.');
    }

    // Lo que pagó (y con qué moneda) se lee ANTES de borrar la fila
    $stmt = $pdo->prepare('SELECT pago_saldo, pago_bono FROM sala_jugadores WHERE sala_id = ? AND usuario_id = ? FOR UPDATE');
    $stmt->execute([$sala_id, $uid]);
    $pago = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$pago) {
        throw new RuntimeException('No estás en esta sala.');
    }

    $stmt = $pdo->prepare('DELETE FROM sala_jugadores WHERE sala_id = ? AND usuario_id = ?');
    $stmt->execute([$sala_id, $uid]);
    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException('No estás en esta sala.');
    }

    reembolsar_entrada($pdo, $uid, $pago, 'Reembolso por salir de la sala #' . $sala_id);
    $monto = round((float) $pago['pago_saldo'] + (float) $pago['pago_bono'], 2);

    $aviso = '';
    if ((int) $sala['creador_id'] === $uid) {
        // Si sale el organizador, la sala pasa al jugador más antiguo (titulares primero)...
        $stmt = $pdo->prepare("SELECT usuario_id FROM sala_jugadores WHERE sala_id = ?
                               ORDER BY (tipo_slot = 'titular') DESC, id ASC LIMIT 1");
        $stmt->execute([$sala_id]);
        $nuevo_creador = $stmt->fetchColumn();
        if ($nuevo_creador) {
            $pdo->prepare('UPDATE salas SET creador_id = ? WHERE id = ?')->execute([(int) $nuevo_creador, $sala_id]);
            $aviso = ' La organización de la sala pasó a otro jugador.';
        } else {
            // ...y si no queda nadie, la sala se cierra
            $pdo->prepare("UPDATE salas SET estado = 'cancelada', canales_par = NULL WHERE id = ?")->execute([$sala_id]);
            $aviso = ' Como no quedaba nadie, la sala se cerró.';
        }
    }

    $pdo->commit();
    redirigir_msg('/index.php', 'Has salido de la sala.'
        . ($monto > 0 ? ' Se reembolsaron S/ ' . number_format($monto, 2) . '.' : '') . $aviso);
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg($volver, $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg($volver, 'Error al salir de la sala. No se cambió nada.');
}
