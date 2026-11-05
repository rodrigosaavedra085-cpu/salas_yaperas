<?php
// public/salas/listo.php
// Un titular confirma (o quita) que está listo. Así nadie queda AFK al empezar el draft.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

requiere_login();

$uid     = (int) $_SESSION['usuario_id'];
$sala_id = (int) ($_POST['sala_id'] ?? 0);
$valor   = (($_POST['valor'] ?? '1') === '1') ? 1 : 0;

if ($sala_id <= 0) {
    redirigir('/index.php');
}
$volver = '/salas/ver.php?id=' . $sala_id;
exigir_post_csrf($volver);

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT estado FROM salas WHERE id = ? FOR UPDATE');
    $stmt->execute([$sala_id]);
    $estado = $stmt->fetchColumn();

    if (!in_array($estado, ['esperando', 'llena'], true)) {
        throw new RuntimeException('Ya no se puede cambiar la confirmación en esta sala.');
    }

    $stmt = $pdo->prepare("SELECT tipo_slot FROM sala_jugadores WHERE sala_id = ? AND usuario_id = ?");
    $stmt->execute([$sala_id, $uid]);
    $tipo = $stmt->fetchColumn();
    if ($tipo === false) {
        throw new RuntimeException('No estás en esta sala.');
    }
    if ($tipo !== 'titular') {
        throw new RuntimeException('Solo los titulares confirman. Estás en la lista de espera.');
    }

    $pdo->prepare('UPDATE sala_jugadores SET listo = ? WHERE sala_id = ? AND usuario_id = ?')
        ->execute([$valor, $sala_id, $uid]);

    $pdo->commit();
    redirigir_msg($volver, $valor ? '¡Confirmado! Quedaste como listo.' : 'Quitaste tu confirmación.');
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg($volver, $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg($volver, 'No se pudo guardar. ¿Ejecutaste migracion_draft.sql?');
}
