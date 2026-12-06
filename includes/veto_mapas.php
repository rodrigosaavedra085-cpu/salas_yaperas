<?php
// includes/veto_mapas.php
// Veto de mapas de CS2: tras el draft de jugadores, los capitanes se turnan para BANEAR un mapa
// (Equipo A empieza) hasta que queda uno solo. Cada turno tiene un tiempo limite; si se acaba,
// se banea un mapa al azar por ese capitan. Requiere migracion_veto_mapas.sql.

if (!defined('VETO_SEGUNDOS')) {
    define('VETO_SEGUNDOS', 30);   // tiempo por turno
}

/** Mapas en competencia: clave (nombre del archivo en assets/images/cs2/mapas/) => nombre visible. */
function veto_mapas_pool(): array
{
    return [
        'dust2'    => 'Dust II',
        'mirage'   => 'Mirage',
        'inferno'  => 'Inferno',
        'nuke'     => 'Nuke',
        'vertigo'  => 'Vertigo',
        'overpass' => 'Overpass',
    ];
}

function veto_nombre_mapa(?string $clave): string
{
    $clave = (string) $clave;
    return veto_mapas_pool()[$clave] ?? ucfirst($clave);
}

/** ¿Esta instalacion ya tiene las columnas/tabla del veto? (la fila de `salas` las trae con SELECT *) */
function veto_instalado(array $sala): bool
{
    return array_key_exists('veto_limite', $sala) && array_key_exists('mapa', $sala);
}

/** Equipo al que le toca banear, segun cuantos bans van (A, B, A, B, A...). */
function veto_turno_por_cantidad(int $bans): string
{
    return ($bans % 2 === 0) ? 'radiant' : 'dire';
}

/**
 * Estado actual del veto de una sala:
 *  activo, turno, bans[], restantes[], segundos (restantes del turno), total_bans
 */
function veto_estado(PDO $pdo, int $sala_id): array
{
    $vacio = ['activo' => false, 'turno' => null, 'bans' => [], 'restantes' => [], 'segundos' => 0, 'mapa' => null];
    try {
        $stmt = $pdo->prepare('SELECT juego, estado, draft_turno, mapa, veto_limite,
                                      GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), veto_limite)) AS segundos
                               FROM salas WHERE id = ?');
        $stmt->execute([$sala_id]);
        $sala = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$sala || $sala['juego'] !== 'csgo') {
            return $vacio;
        }
        $stmt = $pdo->prepare('SELECT mapa, equipo, usuario_id, automatico, orden FROM sala_veto_mapas WHERE sala_id = ? ORDER BY orden');
        $stmt->execute([$sala_id]);
        $bans = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return $vacio;   // migracion pendiente
    }

    $baneados  = array_column($bans, 'mapa');
    $restantes = array_values(array_diff(array_keys(veto_mapas_pool()), $baneados));
    $activo    = ($sala['estado'] === 'draft' && empty($sala['draft_turno']) && empty($sala['mapa'])
                  && !empty($sala['veto_limite']) && count($restantes) > 1);

    return [
        'activo'    => $activo,
        'turno'     => $activo ? veto_turno_por_cantidad(count($bans)) : null,
        'bans'      => $bans,
        'restantes' => $restantes,
        'segundos'  => (int) $sala['segundos'],
        'mapa'      => $sala['mapa'] ?: null,
    ];
}

/** Inicia el veto (se llama cuando termina el draft de jugadores). Debe ir dentro de una transaccion abierta. */
function veto_iniciar(PDO $pdo, int $sala_id): void
{
    $pdo->prepare('DELETE FROM sala_veto_mapas WHERE sala_id = ?')->execute([$sala_id]);
    $pdo->prepare('UPDATE salas SET mapa = NULL, veto_limite = DATE_ADD(NOW(), INTERVAL ' . (int) VETO_SEGUNDOS . ' SECOND) WHERE id = ?')
        ->execute([$sala_id]);
}

/** Borra el veto (al cancelar el draft o reiniciar la sala). */
function veto_reiniciar(PDO $pdo, int $sala_id): void
{
    try {
        $pdo->prepare('DELETE FROM sala_veto_mapas WHERE sala_id = ?')->execute([$sala_id]);
        $pdo->prepare('UPDATE salas SET mapa = NULL, veto_limite = NULL WHERE id = ?')->execute([$sala_id]);
    } catch (Throwable $e) {
        // sin migracion: nada que limpiar
    }
}

/**
 * Registra un ban. $usuario_id = quien lo hace (null si es automatico por tiempo).
 * $solo_si_vencido = true => solo banea si el tiempo del turno ya se acabo (ban automatico).
 * Devuelve un mensaje de exito; lanza RuntimeException si no se puede.
 */
function veto_aplicar_ban(PDO $pdo, int $sala_id, ?string $mapa, ?int $usuario_id, bool $solo_si_vencido = false): string
{
    $propia = !$pdo->inTransaction();
    if ($propia) {
        $pdo->beginTransaction();
    }
    try {
        $stmt = $pdo->prepare('SELECT *, (veto_limite IS NOT NULL AND veto_limite <= NOW()) AS vencido FROM salas WHERE id = ? FOR UPDATE');
        $stmt->execute([$sala_id]);
        $sala = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$sala || $sala['juego'] !== 'csgo' || !veto_instalado($sala)) {
            throw new RuntimeException('Esta sala no tiene veto de mapas.');
        }
        if ($sala['estado'] !== 'draft' || !empty($sala['draft_turno']) || !empty($sala['mapa']) || empty($sala['veto_limite'])) {
            throw new RuntimeException('El veto de mapas no está en curso.');
        }
        if ($solo_si_vencido && !$sala['vencido']) {
            throw new RuntimeException('El turno todavía tiene tiempo.');
        }

        $stmt = $pdo->prepare('SELECT mapa FROM sala_veto_mapas WHERE sala_id = ? ORDER BY orden');
        $stmt->execute([$sala_id]);
        $baneados  = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $restantes = array_values(array_diff(array_keys(veto_mapas_pool()), $baneados));
        if (count($restantes) <= 1) {
            throw new RuntimeException('Ya quedó un solo mapa.');
        }

        $turno = veto_turno_por_cantidad(count($baneados));

        if ($usuario_id !== null) {
            // Solo el capitan al que le toca (o un admin/mod por el)
            $stmt = $pdo->prepare('SELECT usuario_id FROM sala_jugadores WHERE sala_id = ? AND draft_equipo = ? AND es_capitan = 1 LIMIT 1');
            $stmt->execute([$sala_id, $turno]);
            $capitan = (int) $stmt->fetchColumn();
            if ($usuario_id !== $capitan && !in_array(rol_actual($pdo), ['admin', 'mod'], true)) {
                throw new RuntimeException('No es tu turno de banear.');
            }
            if ($mapa === null || !in_array($mapa, $restantes, true)) {
                throw new RuntimeException('Ese mapa ya fue baneado o no existe.');
            }
            $automatico = 0;
        } else {
            $mapa       = $restantes[random_int(0, count($restantes) - 1)];
            $automatico = 1;
        }

        $pdo->prepare('INSERT INTO sala_veto_mapas (sala_id, mapa, equipo, usuario_id, automatico, orden) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$sala_id, $mapa, $turno, $usuario_id, $automatico, count($baneados) + 1]);

        $restantes = array_values(array_diff($restantes, [$mapa]));
        if (count($restantes) === 1) {
            // Quedó un solo mapa: ese se juega
            $pdo->prepare('UPDATE salas SET mapa = ?, veto_limite = NULL WHERE id = ?')->execute([$restantes[0], $sala_id]);
            $msg = 'Veto terminado: se juega ' . veto_nombre_mapa($restantes[0]) . '.';
        } else {
            $pdo->prepare('UPDATE salas SET veto_limite = DATE_ADD(NOW(), INTERVAL ' . (int) VETO_SEGUNDOS . ' SECOND) WHERE id = ?')->execute([$sala_id]);
            $msg = ($automatico ? 'Tiempo agotado: se baneó ' : 'Baneaste ') . veto_nombre_mapa($mapa) . '.';
        }

        if ($propia) {
            $pdo->commit();
        }
        return $msg;
    } catch (Throwable $e) {
        if ($propia && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Si el tiempo del turno se acabó, banea un mapa al azar. Se llama al cargar la sala y desde estado.php. */
function veto_procesar_timeout(PDO $pdo, int $sala_id): void
{
    try {
        $st = $pdo->prepare("SELECT 1 FROM salas WHERE id = ? AND juego = 'csgo' AND estado = 'draft' AND mapa IS NULL AND veto_limite IS NOT NULL AND veto_limite <= NOW()");
        $st->execute([$sala_id]);
        if ($st->fetchColumn()) {
            veto_aplicar_ban($pdo, $sala_id, null, null, true);
        }
    } catch (Throwable $e) {
        // sin migracion, o alguien más ya lo procesó
    }
}
