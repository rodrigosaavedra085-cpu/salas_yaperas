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
    // Las rutas internas ("/auth/login.php") se completan con la ruta base del proyecto
    if ($url !== '' && $url[0] === '/' && substr($url, 0, 2) !== '//' && defined('BASE_URL')) {
        $url = BASE_URL . $url;
    }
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

/* ===================== Tipos de sala ===================== */

/**
 * Tipos de sala que puede crear el staff:
 *  amistoso     → entrada gratis, sin premios ni comisión.
 *  normal       → "con comisión": la plataforma cobra S/ 1 por titular (lo de siempre).
 *  sin_comision → los jugadores apuestan y los ganadores se llevan TODO el pozo.
 *  bono         → como "con comisión", pero la casa suma un bono extra al premio de los ganadores.
 */
function tipos_sala(): array
{
    return [
        'normal' => [
            'nombre' => 'Con comisión', 'icono' => '💰',
            'desc'   => 'La sala de siempre: S/ ' . number_format(comision_por_jugador(), 2) . ' de comisión por jugador.',
        ],
        'sin_comision' => [
            'nombre' => 'Sin comisión', 'icono' => '🏆',
            'desc'   => 'Los ganadores se llevan todo el pozo. La plataforma no cobra.',
        ],
        'bono' => [
            'nombre' => 'Con bono', 'icono' => '🎁',
            'desc'   => 'La casa suma un bono extra al premio de los ganadores.',
        ],
        'amistoso' => [
            'nombre' => 'Amistoso', 'icono' => '🤝',
            'desc'   => 'Entrada gratis. Se juega por diversión: no hay premios.',
        ],
    ];
}

/** Tipo de la sala. Si la columna aún no existe (BD sin migrar) cuenta como "normal". */
function tipo_sala(array $sala): string
{
    $t = (string) ($sala['tipo'] ?? 'normal');
    return isset(tipos_sala()[$t]) ? $t : 'normal';
}

function sala_es_gratis(array $sala): bool
{
    return tipo_sala($sala) === 'amistoso';
}

/** Comisión por titular según el tipo de sala. */
function comision_sala(array $sala): float
{
    return in_array(tipo_sala($sala), ['normal', 'bono'], true) ? comision_por_jugador() : 0.0;
}

/** Bono que pone la casa (solo salas "bono"). */
function bono_sala(array $sala): float
{
    return tipo_sala($sala) === 'bono' ? max(0.0, round((float) ($sala['bono'] ?? 0), 2)) : 0.0;
}

/**
 * Reparte el dinero de una sala. Todo en un solo lugar para que la pantalla de crear,
 * los listados y el pago de premios den SIEMPRE los mismos números.
 *
 * @return array{pozo:float,comision:float,bono:float,neto:float,premio:float}
 *   pozo = lo que pagaron los titulares · neto = pozo − comisión + bono
 *   premio = lo que recibe CADA ganador (redondeado hacia abajo al centavo)
 */
function calcular_reparto(array $sala, int $titulares, int $ganadores): array
{
    if (sala_es_gratis($sala) || $ganadores <= 0) {
        return ['pozo' => 0.0, 'comision' => 0.0, 'bono' => 0.0, 'neto' => 0.0, 'premio' => 0.0];
    }
    $pozo     = round((float) $sala['monto_apuesta'] * $titulares, 2);
    $comision = round(comision_sala($sala) * $titulares, 2);
    $bono     = bono_sala($sala);
    $neto     = round($pozo - $comision + $bono, 2);
    $premio   = floor(($neto / $ganadores) * 100) / 100;
    return ['pozo' => $pozo, 'comision' => $comision, 'bono' => $bono, 'neto' => $neto, 'premio' => $premio];
}

/** Premio estimado por ganador con la sala llena (10 titulares, 5 ganadores). */
function premio_estimado_sala(array $sala, int $titulares = 10): float
{
    return calcular_reparto($sala, $titulares, intdiv($titulares, 2))['premio'];
}

/**
 * Agrega las columnas `tipo` y `bono` a `salas` si todavía no existen (se ejecuta sola, una vez).
 * Equivale a ejecutar migracion_tipos_sala.sql en phpMyAdmin.
 */
function asegurar_tipos_sala(PDO $pdo): void
{
    try {
        $existe = (int) $pdo->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salas' AND COLUMN_NAME = 'tipo'"
        )->fetchColumn();
        if ($existe === 0) {
            $pdo->exec("ALTER TABLE salas
                ADD COLUMN tipo ENUM('normal','amistoso','sin_comision','bono') NOT NULL DEFAULT 'normal' AFTER juego,
                ADD COLUMN bono DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER monto_apuesta");
        }
    } catch (Throwable $e) {
        error_log('asegurar_tipos_sala: ' . $e->getMessage());
    }
}

/* ===================== Dinero ===================== */

/**
 * Suma o resta dinero a un usuario Y deja registro en el libro de movimientos.
 * DEBE llamarse dentro de una transacción ($pdo->beginTransaction()).
 *
 *  $delta   > 0 entra dinero, < 0 sale dinero
 *  $tipo    recarga | apuesta | premio | retiro | reembolso | ajuste
 *  $moneda  'saldo' (normal, retirable) | 'bono' (solo para jugar, NO retirable)
 *
 * Devuelve el saldo nuevo de esa moneda. Lanza RuntimeException si no alcanza.
 */
function ajustar_saldo(PDO $pdo, int $uid, float $delta, string $tipo, string $descripcion, string $moneda = 'saldo'): float
{
    $col = ($moneda === 'bono') ? 'saldo_bono' : 'saldo';   // lista blanca: nunca viene del usuario
    $moneda = ($col === 'saldo_bono') ? 'bono' : 'saldo';

    $stmt = $pdo->prepare("SELECT {$col} FROM usuarios WHERE id = ? FOR UPDATE");
    $stmt->execute([$uid]);
    $antes = $stmt->fetchColumn();
    if ($antes === false) {
        throw new RuntimeException('Usuario no encontrado.');
    }

    $antes = round((float) $antes, 2);
    // Movimiento de S/ 0 (salas amistosas): no se toca el saldo ni se ensucia el historial
    if (round($delta, 2) == 0.0) {
        return $antes;
    }
    $nuevo = round($antes + $delta, 2);
    if ($nuevo < 0) {
        throw new RuntimeException($moneda === 'bono' ? 'Saldo bono insuficiente.' : 'Saldo insuficiente.');
    }

    $pdo->prepare("UPDATE usuarios SET {$col} = ? WHERE id = ?")->execute([$nuevo, $uid]);
    $pdo->prepare(
        'INSERT INTO movimientos (usuario_id, tipo, moneda, monto, saldo_anterior, saldo_resultante, descripcion)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([$uid, $tipo, $moneda, round(abs($delta), 2), $antes, $nuevo, mb_substr($descripcion, 0, 250)]);

    return $nuevo;
}

/**
 * Cobra una entrada a sala. Gasta PRIMERO el saldo bono y lo que falte sale del saldo normal.
 * Devuelve cuánto salió de cada moneda para guardarlo en sala_jugadores (así el reembolso
 * devuelve cada moneda a su lugar). Lanza RuntimeException('Saldo insuficiente.') si no alcanza.
 * DEBE llamarse dentro de una transacción.
 *
 * @return array{saldo:float,bono:float}
 */
function cobrar_entrada(PDO $pdo, int $uid, float $costo, string $descripcion): array
{
    $costo = round($costo, 2);
    if ($costo <= 0) {
        return ['saldo' => 0.0, 'bono' => 0.0];
    }

    $stmt = $pdo->prepare('SELECT saldo, saldo_bono FROM usuarios WHERE id = ? FOR UPDATE');
    $stmt->execute([$uid]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$fila) {
        throw new RuntimeException('Usuario no encontrado.');
    }
    $saldo = round((float) $fila['saldo'], 2);
    $bono  = round((float) $fila['saldo_bono'], 2);

    if (round($saldo + $bono, 2) < $costo) {
        throw new RuntimeException('Saldo insuficiente.');
    }

    $de_bono  = round(min($bono, $costo), 2);
    $de_saldo = round($costo - $de_bono, 2);

    if ($de_bono > 0) {
        ajustar_saldo($pdo, $uid, -$de_bono, 'apuesta', $descripcion . ' (saldo bono)', 'bono');
    }
    if ($de_saldo > 0) {
        ajustar_saldo($pdo, $uid, -$de_saldo, 'apuesta', $descripcion, 'saldo');
    }
    return ['saldo' => $de_saldo, 'bono' => $de_bono];
}

/**
 * Devuelve una entrada a sala, cada moneda a donde salió.
 * $pago = fila de sala_jugadores (pago_saldo, pago_bono). DEBE llamarse dentro de una transacción.
 */
function reembolsar_entrada(PDO $pdo, int $uid, array $pago, string $descripcion): void
{
    $de_saldo = round((float) ($pago['pago_saldo'] ?? 0), 2);
    $de_bono  = round((float) ($pago['pago_bono'] ?? 0), 2);
    if ($de_saldo > 0) {
        ajustar_saldo($pdo, $uid, $de_saldo, 'reembolso', $descripcion, 'saldo');
    }
    if ($de_bono > 0) {
        ajustar_saldo($pdo, $uid, $de_bono, 'reembolso', $descripcion . ' (saldo bono)', 'bono');
    }
}

/* ===================== Roles y sanciones ===================== */

/** Jerarquía de roles: solo se puede sancionar a alguien de rango MENOR. */
function rango_rol(string $rol): int
{
    return ['cliente' => 1, 'socio' => 1, 'mod' => 2, 'admin' => 3][$rol] ?? 0;
}

/** Condición SQL de "sanción vigente" (sin expirar y sin levantar). */
const SQL_SANCION_VIGENTE = "activo = 1 AND (expira_en IS NULL OR expira_en > NOW())";

/**
 * Sanción vigente de un usuario ('ban' o 'silencio'), o null.
 * Si la tabla aún no existe (migración sin ejecutar) devuelve null en vez de romper la página.
 */
function sancion_vigente(PDO $pdo, int $uid, string $tipo): ?array
{
    try {
        $stmt = $pdo->prepare('SELECT * FROM sanciones WHERE usuario_id = ? AND tipo = ? AND ' . SQL_SANCION_VIGENTE . '
                               ORDER BY id DESC LIMIT 1');
        $stmt->execute([$uid, $tipo]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
        error_log('sancion_vigente: ' . $e->getMessage());
        return null;
    }
}

/** Texto "hasta el 05/12/2026 14:30" o "de forma permanente". */
function sancion_hasta_texto(array $sancion): string
{
    return empty($sancion['expira_en'])
        ? 'de forma permanente'
        : 'hasta el ' . date('d/m/Y H:i', strtotime($sancion['expira_en']));
}

/**
 * Si el usuario con sesión está baneado lo manda a la pantalla de baneo.
 * Deja pasar solo lo imprescindible: ver el baneo, cerrar sesión, la lista pública de baneados
 * y su billetera (para que pueda pedir el retiro de su dinero; igual lo aprueba un admin).
 */
function aplicar_baneo(PDO $pdo): void
{
    if (empty($_SESSION['usuario_id'])) {
        return;
    }
    $actual = str_replace('\\', '/', $_SERVER['PHP_SELF'] ?? '');
    foreach (['/auth/baneado.php', '/auth/logout.php', '/baneados.php', '/billetera/retirar.php', '/billetera/historial.php'] as $libre) {
        if (substr($actual, -strlen($libre)) === $libre) {
            return;
        }
    }
    if (sancion_vigente($pdo, (int) $_SESSION['usuario_id'], 'ban')) {
        redirigir('/auth/baneado.php');
    }
}

/** Duraciones que se pueden elegir al banear o silenciar: etiqueta => minutos (0 = permanente). */
function duraciones_sancion(): array
{
    return [
        '10 minutos' => 10,
        '1 hora'     => 60,
        '24 horas'   => 1440,
        '7 días'     => 10080,
        '30 días'    => 43200,
        'Permanente' => 0,
    ];
}

/** Anota una acción del panel en la bitácora. */
function registrar_admin_log(PDO $pdo, int $admin_id, int $usuario_id, string $accion, string $detalle): void
{
    $pdo->prepare('INSERT INTO admin_log (admin_id, usuario_id, accion, detalle) VALUES (?, ?, ?, ?)')
        ->execute([$admin_id, $usuario_id, $accion, mb_substr($detalle, 0, 250)]);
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
        SELECT sj.id AS registro_id, sj.usuario_id, sj.tipo_slot, sj.es_capitan, sj.equipo,
               sj.listo, sj.draft_equipo, sj.draft_orden, sj.pago_saldo, sj.pago_bono,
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

    // Sin draft: cada capitán va a un equipo distinto (el 1.º a Radiant, el 2.º a Dire).
    // El resto va al equipo que eligió (columna sj.equipo; cada jugador lo cambia solo o lo jala un
    // capitán). Si ese equipo ya está lleno, pasa al otro. Mitad = titulares del juego / 2.
    $st = $pdo->prepare('SELECT juego FROM salas WHERE id = ?');
    $st->execute([$sala_id]);
    $juego = $st->fetchColumn() ?: 'dota2';
    $mitad = intdiv((int) (juegos_config()[$juego]['jugadores'] ?? 10), 2);

    $capitanes = $otros = [];
    foreach ($titulares as $t) {
        if (!empty($t['es_capitan']) && count($capitanes) < 2) {
            $capitanes[] = $t;
        } else {
            $otros[] = $t;
        }
    }

    $radiant = $dire = $sobran = [];
    if (isset($capitanes[0])) {
        $radiant[] = $capitanes[0];
    }
    if (isset($capitanes[1])) {
        $dire[] = $capitanes[1];
    }
    foreach ($otros as $t) {
        $quiere_dire = (($t['equipo'] ?? 'radiant') === 'dire');
        if ($quiere_dire && count($dire) < $mitad) {
            $dire[] = $t;
        } elseif (!$quiere_dire && count($radiant) < $mitad) {
            $radiant[] = $t;
        } elseif (count($radiant) < $mitad) {
            $radiant[] = $t;
        } elseif (count($dire) < $mitad) {
            $dire[] = $t;
        } else {
            $sobran[] = $t;
        }
    }

    return [
        'radiant'  => $radiant,
        'dire'     => $dire,
        'reservas' => array_merge($reservas, $sobran),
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
    try {
        // con veto de mapas (CS2): cada ban cambia mapa/veto_limite y la página se recarga sola
        $stmt = $pdo->prepare('SELECT estado, draft_turno, creador_id, mapa, veto_limite FROM salas WHERE id = ?');
        $stmt->execute([$sala_id]);
    } catch (Throwable $e) {
        $stmt = $pdo->prepare('SELECT estado, draft_turno, creador_id FROM salas WHERE id = ?');
        $stmt->execute([$sala_id]);
    }
    $sala = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS n, COALESCE(MAX(id),0) AS ultimo, COALESCE(SUM(listo),0) AS listos,
               COALESCE(SUM(tipo_slot = 'titular'),0) AS titulares,
               COALESCE(SUM(draft_equipo IS NOT NULL),0) AS elegidos, COALESCE(SUM(es_capitan),0) AS capitanes,
               COALESCE(SUM(equipo = 'dire'),0) AS en_dire
        FROM sala_jugadores WHERE sala_id = ?
    ");
    $stmt->execute([$sala_id]);
    return md5(json_encode([$sala, $stmt->fetch(PDO::FETCH_ASSOC)]));
}

/* ===================== Juegos ===================== */

/**
 * Juegos de la plataforma. Para agregar uno nuevo: una fila aquí, su logo en
 * public/assets/images/juegos/<clave>.png y la clave en el ENUM de salas.juego (ver migracion_juego.sql).
 *  - jugadores: cuántos titulares tiene la sala
 *  - habilitado: false = aparece como "Próximamente" y no se puede crear
 */
function juegos_config(): array
{
    return [
        'dota2' => ['nombre' => 'Dota 2',         'jugadores' => 10, 'formato' => '5 vs 5', 'descripcion' => '5 vs 5 · Captains Mode', 'habilitado' => true],
        'csgo'  => ['nombre' => 'CS:GO',          'jugadores' => 10, 'formato' => '5 vs 5', 'descripcion' => 'Competitivo',             'habilitado' => true],
        'l4d2'  => ['nombre' => 'Left 4 Dead 2',  'jugadores' => 8,  'formato' => '4 vs 4', 'descripcion' => 'Cooperativo / Versus',    'habilitado' => true],
    ];
}

/** URL del logo de un juego. */
function juego_logo_url(string $juego): string
{
    $base = defined('BASE_URL') ? BASE_URL : '';
    return $base . '/assets/images/juegos/' . rawurlencode($juego) . '.png';
}

/** Cantidad de titulares de una sala según su juego (10 para Dota/CS, 8 para L4D2). */
function jugadores_por_sala(array $sala): int
{
    return (int) (juegos_config()[$sala['juego'] ?? 'dota2']['jugadores'] ?? 10);
}

/* ===================== Control de baneos (se aplica en todas las páginas) ===================== */
if (isset($pdo) && $pdo instanceof PDO) {
    aplicar_baneo($pdo);
}
