<?php
// includes/helpers.php
// Funciones compartidas por todas las páginas: seguridad, mensajes, saldo y equipos.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ===================== Básicos ===================== */

/** Escapa texto para mostrarlo en HTML de forma segura. */
function h($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

/** Redirige y termina el script. */
function redirigir(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** Redirige agregando ?msg=... (las páginas de salas ya muestran ese mensaje). */
function redirigir_msg(string $url, string $mensaje): void
{
    $sep = (strpos($url, '?') === false) ? '?' : '&';
    redirigir($url . $sep . 'msg=' . urlencode($mensaje));
}

/** Si no hay sesión iniciada, manda al login. */
function requiere_login(): void
{
    if (empty($_SESSION['usuario_id'])) {
        redirigir('/auth/login.php');
    }
}

/* ===================== CSRF ===================== */

/** Token anti-CSRF: se pone en cada formulario POST. */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_valido(): bool
{
    return !empty($_POST['csrf'])
        && !empty($_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], $_POST['csrf']);
}

/**
 * Exige que la petición sea POST y tenga token CSRF válido.
 * Si no, vuelve a $volver con un mensaje.
 */
function exigir_post_csrf(string $volver): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        redirigir($volver);
    }
    if (!csrf_valido()) {
        redirigir_msg($volver, 'Sesión expirada. Inténtalo de nuevo.');
    }
}

/* ===================== Mensajes temporales ===================== */

/** tipo: ok | error | info */
function set_flash(string $tipo, string $mensaje): void
{
    $_SESSION['flash'] = ['tipo' => $tipo, 'mensaje' => $mensaje];
}

function mostrar_flash(): void
{
    if (empty($_SESSION['flash'])) {
        return;
    }
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);

    $clase = $f['tipo'] === 'ok' ? 'success' : ($f['tipo'] === 'error' ? 'danger' : 'info');
    echo '<div class="alert alert-' . $clase . ' alert-dismissible fade show" role="alert">'
        . h($f['mensaje'])
        . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>'
        . '</div>';
}

/* ===================== Usuarios y permisos ===================== */

/** Datos del usuario con sesión iniciada (o null si no existe). */
function usuario_actual(PDO $pdo): ?array
{
    if (empty($_SESSION['usuario_id'])) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM usuarios WHERE id = ?');
    $stmt->execute([(int) $_SESSION['usuario_id']]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    return $fila ?: null;
}

/**
 * Solo deja pasar a administradores. El rol se lee SIEMPRE de la base de datos
 * (no de la sesión), así que quitarle el rol a alguien surte efecto al instante.
 */
function requiere_admin(PDO $pdo): array
{
    requiere_login();
    $u = usuario_actual($pdo);
    if (!$u || ($u['rol'] ?? '') !== 'admin') {
        http_response_code(403);
        exit('Acceso denegado. Se requieren permisos de administrador.');
    }
    return $u;
}

/** Rol del usuario con sesión (cliente, socio, mod, admin) o '' si no hay sesión. */
function rol_actual(PDO $pdo): string
{
    $u = usuario_actual($pdo);
    return $u ? (string) ($u['rol'] ?? 'cliente') : '';
}

/** ¿Es personal de la plataforma? (admin o mod) */
function es_staff(PDO $pdo): bool
{
    return in_array(rol_actual($pdo), ['admin', 'mod'], true);
}

/** ¿Es administrador? */
function es_admin(PDO $pdo): bool
{
    return rol_actual($pdo) === 'admin';
}

/**
 * Deja pasar a administradores Y moderadores.
 * Se usa en lo que los mods pueden hacer (ver salas, declarar ganador, validar recargas).
 * Lo delicado (retiros) sigue con requiere_admin().
 */
function requiere_staff(PDO $pdo): array
{
    requiere_login();
    $u = usuario_actual($pdo);
    if (!$u || !in_array($u['rol'] ?? '', ['admin', 'mod'], true)) {
        http_response_code(403);
        exit('Acceso denegado. Solo para el personal de la plataforma.');
    }
    return $u;
}

/** ¿Este usuario puede gestionar la sala? (creador, mod o admin) */
function es_gestor_sala(PDO $pdo, array $sala, int $uid): bool
{
    if ((int) $sala['creador_id'] === $uid) {
        return true;
    }
    $stmt = $pdo->prepare('SELECT rol FROM usuarios WHERE id = ?');
    $stmt->execute([$uid]);
    return in_array($stmt->fetchColumn(), ['admin', 'mod'], true);
}

/**
 * Comisión de la plataforma: S/ 1.00 por cada jugador titular, sin importar la apuesta.
 * (Se puede cambiar poniendo define('COMISION_POR_JUGADOR', 1.50); en config.php)
 */
function comision_por_jugador(): float
{
    return defined('COMISION_POR_JUGADOR') ? (float) COMISION_POR_JUGADOR : 1.00;
}

/** Premio que gana cada ganador en una sala 5v5: (apuesta - comisión) x 2. Con apuesta 6 → 10. */
function premio_estimado_5v5(float $apuesta): float
{
    return max(0.0, round(($apuesta - comision_por_jugador()) * 2, 2));
}

/* ===================== Dinero ===================== */

/**
 * Suma o resta saldo a un usuario Y deja registro en el libro de movimientos.
 * DEBE llamarse dentro de una transacción ($pdo->beginTransaction()).
 *
 *  $delta  > 0 entra dinero, < 0 sale dinero
 *  $tipo   recarga | apuesta | premio | retiro
 *
 * Devuelve el saldo nuevo. Lanza RuntimeException si no alcanza el saldo.
 */
function ajustar_saldo(PDO $pdo, int $uid, float $delta, string $tipo, string $descripcion): float
{
    $stmt = $pdo->prepare('SELECT saldo FROM usuarios WHERE id = ? FOR UPDATE');
    $stmt->execute([$uid]);
    $antes = $stmt->fetchColumn();
    if ($antes === false) {
        throw new RuntimeException('Usuario no encontrado.');
    }

    $antes = round((float) $antes, 2);
    $nuevo = round($antes + $delta, 2);
    if ($nuevo < 0) {
        throw new RuntimeException('Saldo insuficiente.');
    }

    $pdo->prepare('UPDATE usuarios SET saldo = ? WHERE id = ?')->execute([$nuevo, $uid]);
    $pdo->prepare(
        'INSERT INTO movimientos (usuario_id, tipo, monto, saldo_anterior, saldo_resultante, descripcion)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([$uid, $tipo, round(abs($delta), 2), $antes, $nuevo, mb_substr($descripcion, 0, 250)]);

    return $nuevo;
}

/* ===================== Equipos de una sala ===================== */

/** MMR que cuenta de un jugador para el draft: el mayor entre su MMR core y support. */
function mmr_jugador(array $j): int
{
    return max((int) ($j['mmr_core'] ?? 0), (int) ($j['mmr_support'] ?? 0));
}

/**
 * Reparte a los jugadores de una sala.
 *  - Sin draft: los primeros 5 titulares son Radiant y los siguientes 5 Dire (por orden de llegada).
 *  - Con draft: cada titular va al equipo que le tocó (draft_equipo). Los que aún no fueron
 *    elegidos quedan en 'pool'.
 * 'reservas' son los de la lista de espera.
 */
function equipos_de_sala(PDO $pdo, int $sala_id): array
{
    $stmt = $pdo->prepare('
        SELECT sj.id AS registro_id, sj.usuario_id, sj.tipo_slot, sj.es_capitan,
               sj.listo, sj.draft_equipo, sj.draft_orden,
               u.nickname, u.discord_id, u.avatar, u.mmr_core, u.mmr_support
        FROM sala_jugadores sj
        JOIN usuarios u ON u.id = sj.usuario_id
        WHERE sj.sala_id = ?
        ORDER BY sj.id ASC
    ');
    $stmt->execute([$sala_id]);
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $titulares = [];
    $reservas  = [];
    foreach ($filas as $f) {
        if (($f['tipo_slot'] ?? 'titular') === 'reserva') {
            $reservas[] = $f;
        } else {
            $titulares[] = $f;
        }
    }

    $hay_draft = false;
    foreach ($titulares as $t) {
        if (!empty($t['draft_equipo'])) {
            $hay_draft = true;
            break;
        }
    }

    if ($hay_draft) {
        $radiant = $dire = $pool = [];
        foreach ($titulares as $t) {
            if ($t['draft_equipo'] === 'radiant') {
                $radiant[] = $t;
            } elseif ($t['draft_equipo'] === 'dire') {
                $dire[] = $t;
            } else {
                $pool[] = $t;
            }
        }
        $por_orden = fn($a, $b) => (int) $a['draft_orden'] <=> (int) $b['draft_orden'];
        usort($radiant, $por_orden);
        usort($dire, $por_orden);
        return ['radiant' => $radiant, 'dire' => $dire, 'reservas' => $reservas, 'pool' => $pool, 'draft' => true];
    }

    return [
        'radiant'  => array_slice($titulares, 0, 5),
        'dire'     => array_slice($titulares, 5, 5),
        'reservas' => array_merge($reservas, array_slice($titulares, 10)),
        'pool'     => [],
        'draft'    => false,
    ];
}

/**
 * Huella del estado de una sala: si cambia, la página de la sala se recarga sola
 * (alguien se unió, confirmó "listo", eligió en el draft, etc.).
 */
function sala_firma(PDO $pdo, int $sala_id): string
{
    $stmt = $pdo->prepare('SELECT estado, draft_turno, creador_id FROM salas WHERE id = ?');
    $stmt->execute([$sala_id]);
    $sala = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS n, COALESCE(MAX(id),0) AS ultimo, COALESCE(SUM(listo),0) AS listos,
               COALESCE(SUM(tipo_slot = 'titular'),0) AS titulares,
               COALESCE(SUM(draft_equipo IS NOT NULL),0) AS elegidos, COALESCE(SUM(es_capitan),0) AS capitanes
        FROM sala_jugadores WHERE sala_id = ?
    ");
    $stmt->execute([$sala_id]);
    return md5(json_encode([$sala, $stmt->fetch(PDO::FETCH_ASSOC)]));
}
