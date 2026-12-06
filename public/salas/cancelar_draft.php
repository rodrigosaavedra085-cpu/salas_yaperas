<?php
// public/salas/cancelar_draft.php
// Anula el draft y vuelve a la fase de confirmación (los jugadores deberán confirmar "listo" otra vez).
// No toca dinero.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/veto_mapas.php';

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
    if (!es_gestor_sala($pdo, $sala, $uid)) {
        throw new RuntimeException('No tienes permisos para esto.');
    }
    if ($sala['estado'] !== 'draft') {
        throw new RuntimeException('La sala no está en draft.');
    }

    $pdo->prepare('UPDATE sala_jugadores SET draft_equipo = NULL, draft_orden = NULL, listo = 0 WHERE sala_id = ?')
        ->execute([$sala_id]);
    $pdo->prepare("UPDATE salas SET estado = 'esperando', draft_turno = NULL WHERE id = ?")->execute([$sala_id]);
    veto_reiniciar($pdo, $sala_id);   // CS2: borra el veto de mapas

    $pdo->commit();
    redirigir_msg($volver, 'Draft cancelado. Todos deben confirmar "listo" de nuevo.');
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg($volver, $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg($volver, 'No se pudo cancelar el draft.');
}
