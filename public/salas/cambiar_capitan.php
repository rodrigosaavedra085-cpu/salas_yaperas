<?php
// public/salas/cambiar_capitan.php
// Designa o quita capitanes. Hacen falta exactamente 2 (los que harán el draft de equipos).
// Este archivo no existía, aunque ver.php ya tenía los botones.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

requiere_login();

$uid      = (int) $_SESSION['usuario_id'];
$sala_id  = (int) ($_POST['sala_id'] ?? 0);
$objetivo = (int) ($_POST['usuario_id'] ?? 0);
$accion   = $_POST['accion'] ?? '';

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
        throw new RuntimeException('No se puede cambiar el capitán con la partida ya iniciada.');
    }

    $eq        = equipos_de_sala($pdo, $sala_id);
    $titulares = array_merge($eq['radiant'], $eq['dire']);

    $es_titular = false;
    $capitanes  = 0;
    foreach ($titulares as $t) {
        if ((int) $t['usuario_id'] === $objetivo) {
            $es_titular = true;
        }
        if (!empty($t['es_capitan'])) {
            $capitanes++;
        }
    }
    if (!$es_titular) {
        throw new RuntimeException('Solo un titular puede ser capitán.');
    }

    if ($accion === 'designar') {
        // Para el draft hacen falta exactamente 2 capitanes
        if ($capitanes >= 2) {
            throw new RuntimeException('Ya hay 2 capitanes. Quita a uno antes de designar otro.');
        }
        $pdo->prepare('UPDATE sala_jugadores SET es_capitan = 1 WHERE sala_id = ? AND usuario_id = ?')
            ->execute([$sala_id, $objetivo]);
        $mensaje = 'Capitán designado (' . ($capitanes + 1) . '/2).';
    } elseif ($accion === 'quitar') {
        $pdo->prepare('UPDATE sala_jugadores SET es_capitan = 0 WHERE sala_id = ? AND usuario_id = ?')
            ->execute([$sala_id, $objetivo]);
        $mensaje = 'Capitán removido.';
    } else {
        throw new RuntimeException('Acción no válida.');
    }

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
    redirigir_msg($volver, 'Error al cambiar el capitán.');
}
