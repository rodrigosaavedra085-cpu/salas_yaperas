<?php
// public/salas/elegir_jugador.php
// El capitán que tiene el turno elige a un jugador para su equipo.
// Un admin o mod puede elegir por un capitán que no responde (AFK).
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/veto_mapas.php';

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

    if (!$sala || $sala['estado'] !== 'draft' || empty($sala['draft_turno'])) {
        throw new RuntimeException('El draft no está en curso.');
    }
    $turno = $sala['draft_turno'];

    // ¿Quién es el capitán al que le toca?
    $stmt = $pdo->prepare('SELECT usuario_id FROM sala_jugadores WHERE sala_id = ? AND draft_equipo = ? AND es_capitan = 1 LIMIT 1');
    $stmt->execute([$sala_id, $turno]);
    $capitan_turno = (int) $stmt->fetchColumn();

    if ($uid !== $capitan_turno && !in_array(rol_actual($pdo), ['admin', 'mod'], true)) {
        throw new RuntimeException('No es tu turno de elegir.');
    }

    // El elegido debe ser un titular que todavía no tiene equipo
    $stmt = $pdo->prepare("SELECT id FROM sala_jugadores WHERE sala_id = ? AND usuario_id = ? AND tipo_slot = 'titular' AND draft_equipo IS NULL");
    $stmt->execute([$sala_id, $objetivo]);
    $registro = $stmt->fetchColumn();
    if (!$registro) {
        throw new RuntimeException('Ese jugador ya fue elegido o no es titular.');
    }

    $stmt = $pdo->prepare('SELECT COALESCE(MAX(draft_orden), 0) + 1 FROM sala_jugadores WHERE sala_id = ?');
    $stmt->execute([$sala_id]);
    $orden = (int) $stmt->fetchColumn();

    $pdo->prepare('UPDATE sala_jugadores SET draft_equipo = ?, draft_orden = ? WHERE id = ?')
        ->execute([$turno, $orden, $registro]);

    // ¿Quedan jugadores sin equipo?
    $pool = $pdo->prepare("SELECT id FROM sala_jugadores WHERE sala_id = ? AND tipo_slot = 'titular' AND draft_equipo IS NULL ORDER BY id");
    $pool->execute([$sala_id]);
    $restantes = $pool->fetchAll(PDO::FETCH_COLUMN);

    $por_equipo = jugadores_por_sala($sala) / 2;   // 5 en Dota/CS, 4 en L4D2

    $cuenta = $pdo->prepare("SELECT COUNT(*) FROM sala_jugadores WHERE sala_id = ? AND tipo_slot = 'titular' AND draft_equipo = ?");
    $contar = function (string $equipo) use ($cuenta, $sala_id): int {
        $cuenta->execute([$sala_id, $equipo]);
        return (int) $cuenta->fetchColumn();
    };

    // Último jugador: no hay nada que elegir, va al equipo que tenga lugar
    if (count($restantes) === 1) {
        $equipo_ultimo = ($contar('radiant') < $por_equipo) ? 'radiant' : 'dire';
        $orden++;
        $pdo->prepare('UPDATE sala_jugadores SET draft_equipo = ?, draft_orden = ? WHERE id = ?')
            ->execute([$equipo_ultimo, $orden, $restantes[0]]);
        $restantes = [];
    }

    if (!$restantes) {
        $siguiente = null;                                   // draft terminado
    } else {
        $siguiente = ($turno === 'radiant') ? 'dire' : 'radiant';
        if ($contar($siguiente) >= $por_equipo) {
            $siguiente = $turno;                             // el otro equipo ya está completo
        }
    }

    $pdo->prepare('UPDATE salas SET draft_turno = ? WHERE id = ?')->execute([$siguiente, $sala_id]);

    // CS2: al terminar el draft de jugadores empieza el veto de mapas
    $veto_empieza = ($siguiente === null && $sala['juego'] === 'csgo' && veto_instalado($sala));
    if ($veto_empieza) {
        veto_iniciar($pdo, $sala_id);
    }

    $pdo->commit();
    redirigir_msg($volver, $siguiente === null
        ? ($veto_empieza ? '¡Draft terminado! Ahora los capitanes banean mapas.' : '¡Draft terminado! Los equipos están listos.')
        : 'Jugador elegido.');
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg($volver, $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg($volver, 'No se pudo registrar la elección.');
}
