<?php
// public/salas/elegir_equipo.php
// Antes del draft / de iniciar la partida, mueve a un titular a un equipo:
//   - Un CAPITÁN designado solo puede llevar jugadores a SU equipo ("jalar").
//   - Un MOD o ADMIN puede llevar a cualquier jugador a cualquier equipo.
//   - Los jugadores NO eligen equipo por su cuenta.
// Los capitanes no se mueven (uno por equipo).
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

requiere_login();

$uid      = (int) $_SESSION['usuario_id'];
$sala_id  = (int) ($_POST['sala_id'] ?? 0);
$objetivo = (int) ($_POST['usuario_id'] ?? 0);
$destino  = (string) ($_POST['equipo'] ?? '');

if ($sala_id <= 0 || $objetivo <= 0) {
    redirigir('/index.php');
}
$volver = '/salas/ver.php?id=' . $sala_id;
exigir_post_csrf($volver);

$nombres = ['radiant' => 'Radiant', 'dire' => 'Dire'];

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT * FROM salas WHERE id = ? FOR UPDATE');
    $stmt->execute([$sala_id]);
    $sala = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$sala) {
        throw new RuntimeException('Sala no encontrada.');
    }
    // En L4D2 los equipos se llaman Superviviente / Infectado (solo el texto del mensaje)
    if (($sala['juego'] ?? '') === 'l4d2') {
        $nombres = ['radiant' => 'Superviviente', 'dire' => 'Infectado'];
    }
    if (!in_array($sala['estado'], ['esperando', 'llena'], true)) {
        throw new RuntimeException('Ya no se puede cambiar de equipo: el draft o la partida ya empezó.');
    }
    if (!isset($nombres[$destino])) {
        throw new RuntimeException('Equipo no válido.');
    }

    $eq    = equipos_de_sala($pdo, $sala_id);
    $mitad = intdiv(jugadores_por_sala($sala), 2);

    // Dónde está cada titular ahora
    $ubicacion = [];
    foreach (['radiant', 'dire'] as $e) {
        foreach ($eq[$e] as $t) {
            $ubicacion[(int) $t['usuario_id']] = [$e, $t];
        }
    }

    $es_staff    = in_array(rol_actual($pdo), ['admin', 'mod'], true);
    $es_capitan  = isset($ubicacion[$uid]) && !empty($ubicacion[$uid][1]['es_capitan']);

    if (!$es_staff && !$es_capitan) {
        throw new RuntimeException('Solo los capitanes o un moderador pueden elegir jugadores para un equipo.');
    }
    // Un capitán solo jala hacia su propio equipo
    if (!$es_staff && $ubicacion[$uid][0] !== $destino) {
        throw new RuntimeException('Un capitán solo puede llevar jugadores a su propio equipo.');
    }
    if (!isset($ubicacion[$objetivo])) {
        throw new RuntimeException('Ese jugador no es titular.');
    }
    if (!empty($ubicacion[$objetivo][1]['es_capitan'])) {
        throw new RuntimeException('Los capitanes no se mueven: cada uno lidera su equipo.');
    }
    if ($ubicacion[$objetivo][0] === $destino) {
        throw new RuntimeException('Ese jugador ya está en ese equipo.');
    }
    if (count($eq[$destino]) >= $mitad) {
        throw new RuntimeException('Ese equipo ya está completo.');
    }

    $pdo->prepare("UPDATE sala_jugadores SET equipo = ? WHERE sala_id = ? AND usuario_id = ? AND tipo_slot = 'titular'")
        ->execute([$destino, $sala_id, $objetivo]);

    // Comprobación: el jugador tiene que haber quedado en el equipo pedido
    $eq2 = equipos_de_sala($pdo, $sala_id);
    $ok  = false;
    foreach ($eq2[$destino] as $t) {
        if ((int) $t['usuario_id'] === $objetivo) {
            $ok = true;
        }
    }
    if (!$ok) {
        throw new RuntimeException('No se pudo mover: el equipo no tiene lugar.');
    }

    $pdo->commit();
    redirigir_msg($volver, $ubicacion[$objetivo][1]['nickname'] . ' fue llevado a ' . $nombres[$destino] . '.');
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg($volver, $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('elegir_equipo: ' . $e->getMessage());
    redirigir_msg($volver, 'No se pudo cambiar de equipo.');
}
