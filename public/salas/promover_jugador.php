<?php
// public/salas/promover_jugador.php
// Mueve a un jugador entre titulares y reserva (solo antes de iniciar la partida).
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

requiere_login();

$uid      = (int) $_SESSION['usuario_id'];
$sala_id  = (int) ($_POST['sala_id'] ?? 0);
$objetivo = (int) ($_POST['usuario_id'] ?? 0);
$accion   = trim($_POST['accion'] ?? '');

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
        throw new RuntimeException('No tienes permisos para realizar esta acción.');
    }
    if (!in_array($sala['estado'], ['esperando', 'llena'], true)) {
        throw new RuntimeException('No se puede cambiar la posición con la partida ya iniciada.');
    }

    if ($accion === 'mover_espera') {
        $nuevo = 'reserva';
        $mensaje = 'Jugador movido a la reserva.';
    } elseif ($accion === 'subir_titular') {
        $nuevo = 'titular';
        $mensaje = 'Jugador subido a titular.';

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM sala_jugadores WHERE sala_id = ? AND tipo_slot = 'titular'");
        $stmt->execute([$sala_id]);
        $max_titulares = jugadores_por_sala($sala);
        if ((int) $stmt->fetchColumn() >= $max_titulares) {
            throw new RuntimeException('Ya hay ' . $max_titulares . ' titulares. Mueve a alguien a reserva primero.');
        }
    } else {
        throw new RuntimeException('Acción no válida.');
    }

    $stmt = $pdo->prepare('UPDATE sala_jugadores SET tipo_slot = ?, es_capitan = 0, listo = 0 WHERE sala_id = ? AND usuario_id = ?');
    $stmt->execute([$nuevo, $sala_id, $objetivo]);

    $pdo->commit();
    redirigir_msg($volver, $mensaje);
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg($volver, $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg($volver, 'Error al actualizar la posición.');
}
