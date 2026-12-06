<?php
// public/salas/iniciar_draft.php
// El organizador abre el draft de capitanes. Condiciones:
//   - todos los titulares (10 Dota/CS, 8 L4D2) y TODOS confirmaron "listo"
//   - exactamente 2 capitanes designados
// El primer pick lo tiene el capitán con menos MMR (compensa).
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
    if (!es_gestor_sala($pdo, $sala, $uid)) {
        throw new RuntimeException('Solo el organizador, un mod o un admin puede iniciar el draft.');
    }
    if (!in_array($sala['estado'], ['esperando', 'llena'], true)) {
        throw new RuntimeException('El draft ya empezó o la sala está cerrada.');
    }

    $eq        = equipos_de_sala($pdo, $sala_id);
    $titulares = array_merge($eq['radiant'], $eq['dire']);

    $max_titulares = jugadores_por_sala($sala);
    if (count($titulares) !== $max_titulares) {
        throw new RuntimeException('Se necesitan ' . $max_titulares . ' titulares para el draft (hay ' . count($titulares) . ').');
    }

    $faltan = [];
    foreach ($titulares as $t) {
        if (empty($t['listo'])) {
            $faltan[] = $t['nickname'];
        }
    }
    if ($faltan) {
        throw new RuntimeException('Faltan por confirmar "listo": ' . implode(', ', $faltan) . '.');
    }

    $capitanes = array_values(array_filter($titulares, fn($t) => !empty($t['es_capitan'])));
    if (count($capitanes) !== 2) {
        throw new RuntimeException('Debe haber exactamente 2 capitanes (hay ' . count($capitanes) . '). Usa el menú ⋮ de un titular → Designar Capitán.');
    }

    // Limpiar cualquier resto de un draft anterior
    $pdo->prepare('UPDATE sala_jugadores SET draft_equipo = NULL, draft_orden = NULL WHERE sala_id = ?')
        ->execute([$sala_id]);

    $upd = $pdo->prepare('UPDATE sala_jugadores SET draft_equipo = ?, draft_orden = 0 WHERE id = ?');
    $upd->execute(['radiant', $capitanes[0]['registro_id']]);
    $upd->execute(['dire',    $capitanes[1]['registro_id']]);

    // Primer pick: el capitán con MENOS MMR (si empatan, Radiant)
    $turno = (mmr_jugador($capitanes[1]) < mmr_jugador($capitanes[0])) ? 'dire' : 'radiant';

    $pdo->prepare("UPDATE salas SET estado = 'draft', draft_turno = ? WHERE id = ?")->execute([$turno, $sala_id]);

    $pdo->commit();
    redirigir_msg($volver, '¡Draft iniciado! Elige primero ' . ($turno === 'radiant' ? $capitanes[0]['nickname'] : $capitanes[1]['nickname']) . ' (menos MMR).');
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg($volver, $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg($volver, 'No se pudo iniciar el draft. ¿Ejecutaste migracion_draft.sql?');
}
