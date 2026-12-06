<?php
// public/cuenta/perfil.php
// Perfil "La Pecera": pestañas por juego, historial de partidas, nivel, racha y trofeos.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

requiere_login();

$u = usuario_actual($pdo);
if (!$u) {
    header('Location: ' . BASE_URL . '/auth/logout.php');
    exit;
}
$uid = (int) $u['id'];

/* ---------------- Datos base ---------------- */
$stmt = $pdo->prepare('SELECT COUNT(*) FROM salas WHERE creador_id = ?');
$stmt->execute([$uid]);
$salas_creadas = (int) $stmt->fetchColumn();

$roles   = array_filter(array_map('trim', explode(',', (string) ($u['rol_principal'] ?? ''))));
$miembro = !empty($u['created_at']) ? date('d/m/Y', strtotime($u['created_at'])) : '-';
$dias_miembro = !empty($u['created_at']) ? (int) floor((time() - strtotime($u['created_at'])) / 86400) : 0;

$base_img = BASE_URL . '/assets/images';
$JUEGOS = [
    'dota2' => ['nombre' => 'Dota 2',           'corto' => 'Dota 2', 'logo' => $base_img . '/juegos/dota2.png', 'color' => '#e0453a',
                'equipos' => ['radiant' => 'Radiant', 'dire' => 'Dire']],
    'csgo'  => ['nombre' => 'Counter-Strike 2', 'corto' => 'CS2',    'logo' => $base_img . '/juegos/cs2.jpg',   'color' => '#f0922b', 'foto' => true,
                'equipos' => ['radiant' => 'Equipo A · CT', 'dire' => 'Equipo B · TT']],
    'l4d2'  => ['nombre' => 'Left 4 Dead 2',    'corto' => 'L4D2',   'logo' => $base_img . '/juegos/l4d2.png',  'color' => '#6fbf4a',
                'equipos' => ['radiant' => 'Superviviente', 'dire' => 'Infectado']],
    'otros' => ['nombre' => 'Otros juegos',     'corto' => 'Otros',  'logo' => null,                            'color' => '#9b7bff',
                'equipos' => ['radiant' => 'Equipo A', 'dire' => 'Equipo B']],
];
$TIPOS = ['normal' => 'Apuesta', 'amistoso' => 'Amistoso', 'sin_comision' => 'Sin comisión', 'bono' => 'Bono'];

/* ---------------- Partidas del usuario ---------------- */
$filas = [];
try {
    $stmt = $pdo->prepare("
        SELECT sj.sala_id, sj.equipo, sj.pago_saldo, sj.pago_bono, sj.created_at AS unido,
               s.titulo, s.juego, s.tipo, s.monto_apuesta, s.estado, s.ganador
        FROM sala_jugadores sj
        JOIN salas s ON s.id = sj.sala_id
        WHERE sj.usuario_id = ?
        ORDER BY sj.created_at DESC, sj.id DESC
        LIMIT 500
    ");
    $stmt->execute([$uid]);
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('perfil partidas: ' . $e->getMessage());
}

// Premios cobrados por sala (el movimiento dice "Premio sala #N (...)").
$premios = [];
try {
    $stmt = $pdo->prepare("SELECT descripcion, monto FROM movimientos WHERE usuario_id = ? AND tipo = 'premio' AND moneda = 'saldo'");
    $stmt->execute([$uid]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $m) {
        if (preg_match('/#(\d+)/', (string) $m['descripcion'], $mm)) {
            $sid = (int) $mm[1];
            $premios[$sid] = ($premios[$sid] ?? 0) + (float) $m['monto'];
        }
    }
} catch (Throwable $e) {
    error_log('perfil premios: ' . $e->getMessage());
}

/* ---------------- Resultado por partida ---------------- */
$partidas = [];
foreach ($filas as $f) {
    $juego  = isset($JUEGOS[$f['juego']]) ? $f['juego'] : 'otros';
    $apost  = (float) $f['pago_saldo'] + (float) $f['pago_bono'];
    $sid    = (int) $f['sala_id'];
    $res    = 'curso';
    $neto   = 0.0;

    if ($f['estado'] === 'cancelada') {
        $res = 'cancelada';
    } elseif ($f['estado'] === 'finalizada') {
        if (empty($f['ganador'])) {
            $res = 'cerrada';
        } elseif ($f['ganador'] === $f['equipo']) {
            $res  = 'victoria';
            $neto = ($premios[$sid] ?? 0) - $apost;
        } else {
            $res  = 'derrota';
            $neto = -$apost;
        }
    }
    $partidas[] = [
        'sala_id' => $sid,
        'juego'   => $juego,
        'titulo'  => (string) $f['titulo'],
        'tipo'    => (string) $f['tipo'],
        'equipo'  => (string) $f['equipo'],
        'res'     => $res,
        'neto'    => $neto,
        'bono'    => (float) $f['pago_bono'] > 0,
        'ts'      => strtotime((string) $f['unido']) ?: 0,
    ];
}

/** Estadísticas de un conjunto de partidas (ordenadas de la más nueva a la más vieja). */
function pf_stats(array $rows): array
{
    $cron = array_reverse($rows);
    $s = ['jugadas' => 0, 'victorias' => 0, 'derrotas' => 0, 'neto' => 0.0, 'racha' => 0, 'mejor' => 0,
          'forma' => [], 'lado' => [], 'serie' => []];
    $run = 0; $acum = 0.0;
    foreach ($cron as $p) {
        if ($p['res'] === 'cancelada') continue;
        $s['jugadas']++;
        $s['lado'][$p['equipo']] = ($s['lado'][$p['equipo']] ?? 0) + 1;
        $acum += $p['neto'];
        $s['serie'][] = round($acum, 2);
        if ($p['res'] === 'victoria') {
            $s['victorias']++; $run++; $s['mejor'] = max($s['mejor'], $run); $s['forma'][] = 'v';
        } elseif ($p['res'] === 'derrota') {
            $s['derrotas']++; $run = 0; $s['forma'][] = 'd';
        }
    }
    $s['neto']  = round($acum, 2);
    $s['racha'] = $run;
    $s['forma'] = array_slice($s['forma'], -10);
    $s['serie'] = array_slice($s['serie'], -24);
    $dec = $s['victorias'] + $s['derrotas'];
    $s['wr'] = $dec > 0 ? (int) round($s['victorias'] * 100 / $dec) : null;
    return $s;
}

function pf_hace(int $ts): string
{
    if ($ts <= 0) return '';
    $d = time() - $ts;
    if ($d < 60) return 'hace un momento';
    if ($d < 3600) return 'hace ' . floor($d / 60) . ' min';
    if ($d < 86400) return 'hace ' . floor($d / 3600) . ' h';
    if ($d < 86400 * 30) return 'hace ' . floor($d / 86400) . ' d';
    return date('d/m/Y', $ts);
}

function pf_soles(float $v, bool $signo = true): string
{
    $txt = 'S/ ' . number_format(abs($v), 2);
    if (!$signo) return $txt;
    return ($v > 0 ? '+' : ($v < 0 ? '−' : '')) . $txt;
}

/** Polilínea y área del gráfico de corriente de ganancias. */
function pf_spark(array $serie, int $w = 300, int $h = 76): ?array
{
    if (count($serie) < 2) return null;
    $min = min(0, min($serie)); $max = max(0, max($serie));
    $rng = ($max - $min) ?: 1;
    $n = count($serie); $pts = [];
    foreach ($serie as $i => $v) {
        $x = 6 + ($w - 12) * $i / ($n - 1);
        $y = 8 + ($h - 16) * (1 - ($v - $min) / $rng);
        $pts[] = round($x, 1) . ',' . round($y, 1);
    }
    $y0 = round(8 + ($h - 16) * (1 - (0 - $min) / $rng), 1);
    $linea = implode(' ', $pts);
    return ['linea' => $linea, 'area' => $linea . ' ' . round($w - 6, 1) . ',' . $y0 . ' 6,' . $y0, 'y0' => $y0, 'w' => $w, 'h' => $h];
}

/* ---------------- Pestañas por juego ---------------- */
$juegos_usuario = array_filter(array_map('trim', explode(',', (string) ($u['juegos'] ?? 'dota2'))));
$tabs = [];
foreach (array_keys($JUEGOS) as $k) {
    $tiene = in_array($k, $juegos_usuario, true);
    foreach ($partidas as $p) { if ($p['juego'] === $k) { $tiene = true; break; } }
    if ($tiene) $tabs[] = $k;
}
$stats = ['todos' => pf_stats($partidas)];
$por_juego = [];
foreach ($tabs as $k) {
    $por_juego[$k] = array_values(array_filter($partidas, fn($p) => $p['juego'] === $k));
    $stats[$k] = pf_stats($por_juego[$k]);
}
$por_juego['todos'] = $partidas;
$orden_tabs = array_merge(count($tabs) > 1 ? ['todos'] : [], $tabs);
if (!$orden_tabs) $orden_tabs = ['todos'];
$tab_inicial = $orden_tabs[0];

/* ---------------- Nivel de pecera ---------------- */
$total = $stats['todos']['jugadas'];
$niveles = [
    ['n' => 'Pececillo', 'e' => '🐟', 'min' => 0],
    ['n' => 'Barracuda', 'e' => '🐡', 'min' => 5],
    ['n' => 'Tiburón',   'e' => '🦈', 'min' => 20],
    ['n' => 'Megalodón', 'e' => '🐋', 'min' => 50],
];
$nivel_i = 0;
foreach ($niveles as $i => $nv) { if ($total >= $nv['min']) $nivel_i = $i; }
$nivel   = $niveles[$nivel_i];
$sig     = $niveles[$nivel_i + 1] ?? null;
$xp_pct  = $sig ? (int) floor(($total - $nivel['min']) * 100 / ($sig['min'] - $nivel['min'])) : 100;

/* ---------------- Trofeos ---------------- */
$T = $stats['todos'];
$trofeos = [
    ['i' => 'bi-droplet-half',   't' => 'Primer chapuzón',  'd' => 'Jugaste tu primera sala',                 'ok' => $total >= 1],
    ['i' => 'bi-trophy-fill',    't' => 'Primera victoria', 'd' => 'Ganaste una sala',                        'ok' => $T['victorias'] >= 1],
    ['i' => 'bi-fire',           't' => 'En racha',         'd' => '3 victorias seguidas',                     'ok' => $T['mejor'] >= 3],
    ['i' => 'bi-people-fill',    't' => 'Cardumen',         'd' => '10 salas jugadas',                         'ok' => $total >= 10],
    ['i' => 'bi-plus-circle-fill','t' => 'Anfitrión',       'd' => 'Creaste una sala',                         'ok' => $salas_creadas >= 1],
    ['i' => 'bi-link-45deg',     't' => 'Doble vínculo',    'd' => 'Steam y Discord vinculados',               'ok' => !empty($u['steam_id']) && !empty($u['discord_id'])],
    ['i' => 'bi-controller',     't' => 'Todoterreno',      'd' => 'Juegas en 2 o más juegos',                 'ok' => count($juegos_usuario) >= 2],
    ['i' => 'bi-hourglass-split','t' => 'Veterano',         'd' => '30 días en La Pecera',                     'ok' => $dias_miembro >= 30],
];
$trofeos_ok = count(array_filter($trofeos, fn($t) => $t['ok']));

/** Medalla aproximada de Dota según MMR. */
function pf_medalla(int $mmr): string
{
    foreach ([[5420, 'Immortal'], [4620, 'Divine'], [3850, 'Ancient'], [3080, 'Legend'], [2310, 'Archon'], [1540, 'Crusader'], [770, 'Guardian'], [1, 'Herald']] as [$m, $n]) {
        if ($mmr >= $m) return $n;
    }
    return 'Sin calibrar';
}

$v_css = @filemtime(__DIR__ . '/../assets/css/perfil.css') ?: 1;
$v_js  = @filemtime(__DIR__ . '/../assets/js/perfil.js') ?: 1;

require_once __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/perfil.css?v=<?= $v_css ?>">

<div class="pf-shell">
<div class="pf" id="pf" data-tab="<?= h($tab_inicial) ?>">
    <?php mostrar_flash(); ?>

    <!-- ===== Cabecera ===== -->
    <header class="pf-hero">
        <div class="pf-bubbles" id="pf-bubbles" aria-hidden="true"></div>
        <img class="pf-swimmer" src="<?= $base_img ?>/logo-icono.png?v=2" alt="" aria-hidden="true">

        <div class="pf-avatar">
            <div class="pf-avatar-img">
                <?php if (!empty($u['avatar'])): ?>
                    <img src="<?= h($u['avatar']) ?>" alt="">
                <?php else: ?>
                    <span><?= h(strtoupper(mb_substr($u['nickname'], 0, 1))) ?></span>
                <?php endif; ?>
            </div>
            <span class="pf-level-pin" title="Nivel: <?= h($nivel['n']) ?>"><?= $nivel['e'] ?></span>
        </div>

        <div class="pf-id">
            <div class="pf-kicker">PERFIL · LA PECERA</div>
            <h1 class="pf-nick"><?= h($u['nickname']) ?></h1>
            <div class="pf-meta">Miembro desde <?= h($miembro) ?></div>
            <div class="pf-chips">
                <?php foreach ($roles as $rol): ?><span class="pf-chip"><?= h($rol) ?></span><?php endforeach; ?>
            </div>
            <div class="pf-xp" title="<?= $sig ? ($sig['min'] - $total) . ' salas para ' . h($sig['n']) : 'Nivel máximo' ?>">
                <div class="pf-xp-top">
                    <b><?= h($nivel['n']) ?></b>
                    <span><?= $sig ? $total . ' / ' . $sig['min'] . ' salas → ' . h($sig['n']) : 'Nivel máximo alcanzado' ?></span>
                </div>
                <div class="pf-xp-bar"><i style="--w: <?= $xp_pct ?>%"></i></div>
            </div>
        </div>

        <div class="pf-actions">
            <a href="<?= BASE_URL ?>/cuenta/configuracion.php" class="pf-btn"><i class="bi bi-gear"></i> Editar</a>
            <a href="<?= BASE_URL ?>/cuenta/steam.php" class="pf-pill <?= !empty($u['steam_id']) ? 'on' : '' ?>"><i class="bi bi-steam"></i> Steam <em><?= !empty($u['steam_id']) ? '✓' : '+' ?></em></a>
            <a href="<?= BASE_URL ?>/cuenta/discord.php" class="pf-pill <?= !empty($u['discord_id']) ? 'on' : '' ?>"><i class="bi bi-discord"></i> Discord <em><?= !empty($u['discord_id']) ? '✓' : '+' ?></em></a>
        </div>
    </header>

    <!-- ===== Selector de juego ===== -->
    <nav class="pf-tabs" role="tablist" aria-label="Perfil por juego">
        <?php foreach ($orden_tabs as $k):
            $es_todos = $k === 'todos';
            $jg = $es_todos ? null : $JUEGOS[$k]; ?>
            <button type="button" role="tab" class="pf-tab" id="tab-<?= h($k) ?>" data-tab="<?= h($k) ?>"
                    aria-controls="panel-<?= h($k) ?>" aria-selected="<?= $k === $tab_inicial ? 'true' : 'false' ?>"
                    style="--accent: <?= $es_todos ? '#00d2ff' : h($jg['color']) ?>">
                <span class="pf-tab-ico <?= !empty($jg['foto']) ? 'foto' : '' ?>">
                    <?php if ($es_todos): ?><i class="bi bi-grid-fill"></i>
                    <?php elseif ($jg['logo']): ?><img src="<?= h($jg['logo']) ?>" alt="">
                    <?php else: ?><i class="bi bi-controller"></i><?php endif; ?>
                </span>
                <span class="pf-tab-name"><?= $es_todos ? 'Todos' : h($jg['corto']) ?></span>
                <span class="pf-tab-n"><?= (int) $stats[$k]['jugadas'] ?></span>
            </button>
        <?php endforeach; ?>
    </nav>

    <!-- ===== Paneles ===== -->
    <?php foreach ($orden_tabs as $k):
        $es_todos = $k === 'todos';
        $jg = $es_todos ? null : $JUEGOS[$k];
        $S = $stats[$k];
        $lista = $por_juego[$k] ?? [];
        $spark = pf_spark($S['serie']);
        $lado = $S['lado']; arsort($lado);
        $lado_k = $lado ? array_key_first($lado) : null;
        $eq_nombres = $es_todos ? ['radiant' => 'Equipo A', 'dire' => 'Equipo B'] : $jg['equipos'];
        $circ = 213.6;
        $dash = $S['wr'] !== null ? $S['wr'] * $circ / 100 : 0; ?>
        <section class="pf-panel" id="panel-<?= h($k) ?>" role="tabpanel" aria-labelledby="tab-<?= h($k) ?>"
                 style="--accent: <?= $es_todos ? '#00d2ff' : h($jg['color']) ?>" <?= $k === $tab_inicial ? '' : 'hidden' ?>>

            <div class="pf-grid">
                <!-- Columna izquierda: resumen -->
                <div class="pf-col">
                    <div class="pf-card pf-summary">
                        <div class="pf-ring" role="img" aria-label="Win rate <?= $S['wr'] !== null ? $S['wr'] . '%' : 'sin datos' ?>">
                            <svg viewBox="0 0 80 80">
                                <circle class="bg" cx="40" cy="40" r="34"/>
                                <circle class="fg" cx="40" cy="40" r="34" style="--d: <?= round($dash, 1) ?>; --c: <?= $circ ?>"/>
                            </svg>
                            <div class="pf-ring-txt">
                                <strong><?= $S['wr'] !== null ? '<span data-count="' . $S['wr'] . '">' . $S['wr'] . '</span>%' : '—' ?></strong>
                                <small>win rate</small>
                            </div>
                        </div>
                        <div class="pf-tiles">
                            <div class="pf-tile"><small>Partidas</small><strong data-count="<?= $S['jugadas'] ?>"><?= $S['jugadas'] ?></strong></div>
                            <div class="pf-tile win"><small>Victorias</small><strong data-count="<?= $S['victorias'] ?>"><?= $S['victorias'] ?></strong></div>
                            <div class="pf-tile lose"><small>Derrotas</small><strong data-count="<?= $S['derrotas'] ?>"><?= $S['derrotas'] ?></strong></div>
                            <div class="pf-tile <?= $S['neto'] > 0 ? 'win' : ($S['neto'] < 0 ? 'lose' : '') ?>"><small>Balance</small><strong class="sm"><?= h(pf_soles($S['neto'])) ?></strong></div>
                        </div>
                    </div>

                    <div class="pf-card">
                        <div class="pf-card-h">Forma reciente <span><?= $S['racha'] >= 2 ? '🔥 racha de ' . $S['racha'] : ($S['mejor'] ? 'mejor racha: ' . $S['mejor'] : '') ?></span></div>
                        <?php if ($S['forma']): ?>
                            <div class="pf-forma" aria-label="Últimos resultados">
                                <?php foreach ($S['forma'] as $r): ?><i class="<?= $r ?>" title="<?= $r === 'v' ? 'Victoria' : 'Derrota' ?>"><?= $r === 'v' ? 'V' : 'D' ?></i><?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="pf-empty-sm">Gana o pierde una sala y aquí aparecerán tus burbujas.</div>
                        <?php endif; ?>
                        <?php if ($lado_k): ?>
                            <div class="pf-lado">Lado favorito: <b><?= h($eq_nombres[$lado_k] ?? $lado_k) ?></b> <span>(<?= (int) $lado[$lado_k] ?> de <?= (int) $S['jugadas'] ?>)</span></div>
                        <?php endif; ?>
                    </div>

                    <div class="pf-card">
                        <div class="pf-card-h">Corriente de ganancias <span>últimas <?= count($S['serie']) ?></span></div>
                        <?php if ($spark): ?>
                            <svg class="pf-spark" viewBox="0 0 <?= $spark['w'] ?> <?= $spark['h'] ?>" preserveAspectRatio="none" role="img" aria-label="Evolución del balance">
                                <defs><linearGradient id="g-<?= h($k) ?>" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="var(--accent)" stop-opacity=".45"/><stop offset="1" stop-color="var(--accent)" stop-opacity="0"/></linearGradient></defs>
                                <line x1="0" x2="<?= $spark['w'] ?>" y1="<?= $spark['y0'] ?>" y2="<?= $spark['y0'] ?>" class="zero"/>
                                <polygon points="<?= $spark['area'] ?>" fill="url(#g-<?= h($k) ?>)"/>
                                <polyline points="<?= $spark['linea'] ?>" class="line"/>
                            </svg>
                        <?php else: ?>
                            <div class="pf-empty-sm">Se dibuja con tu segunda partida.</div>
                        <?php endif; ?>
                    </div>

                    <?php if ($k === 'dota2' || ($es_todos && in_array('dota2', $tabs, true) && count($tabs) === 1)): ?>
                        <div class="pf-card">
                            <div class="pf-card-h">Dota 2 · MMR</div>
                            <div class="pf-mmr">
                                <div><small>⚔️ Core</small><strong><?= (int) $u['mmr_core'] ?></strong><em><?= h(pf_medalla((int) $u['mmr_core'])) ?></em></div>
                                <div><small>🛡️ Support</small><strong><?= (int) $u['mmr_support'] ?></strong><em><?= h(pf_medalla((int) $u['mmr_support'])) ?></em></div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Columna derecha: historial -->
                <div class="pf-col">
                    <div class="pf-card pf-hist">
                        <div class="pf-card-h big">Últimas partidas <span><?= count($lista) ?> en total</span></div>
                        <?php if (!$lista): ?>
                            <div class="pf-empty">
                                <img src="<?= $base_img ?>/logo-icono.png?v=2" alt="">
                                <p>Aún no hay partidas<?= $es_todos ? '' : ' de ' . h($jg['nombre']) ?>.</p>
                                <a class="pf-btn" href="<?= BASE_URL ?>/index.php">Buscar una sala</a>
                            </div>
                        <?php else: ?>
                            <ul class="pf-list">
                                <?php foreach ($lista as $i => $p):
                                    $pj = $JUEGOS[$p['juego']];
                                    $etq = ['victoria' => 'Victoria', 'derrota' => 'Derrota', 'cancelada' => 'Cancelada', 'curso' => 'En curso', 'cerrada' => 'Finalizada'][$p['res']];
                                    $neto_txt = in_array($p['res'], ['victoria', 'derrota'], true) && $p['neto'] != 0 ? pf_soles($p['neto']) : ($p['res'] === 'cancelada' ? 'Reembolsada' : '');
                                    ?>
                                    <li class="pf-row <?= h($p['res']) ?>" <?= $i >= 8 ? 'data-extra hidden' : '' ?> style="--gc: <?= h($pj['color']) ?>">
                                        <a href="<?= BASE_URL ?>/salas/ver.php?id=<?= (int) $p['sala_id'] ?>">
                                            <span class="pf-gico <?= !empty($pj['foto']) ? 'foto' : '' ?>">
                                                <?php if ($pj['logo']): ?><img src="<?= h($pj['logo']) ?>" alt="<?= h($pj['corto']) ?>" loading="lazy"><?php else: ?><i class="bi bi-controller"></i><?php endif; ?>
                                            </span>
                                            <span class="pf-rmain">
                                                <b>Sala #<?= (int) $p['sala_id'] ?> <span>· <?= h($p['titulo']) ?></span></b>
                                                <small>
                                                    <?= h($pj['equipos'][$p['equipo']] ?? ucfirst($p['equipo'])) ?>
                                                    · <?= h($TIPOS[$p['tipo']] ?? $p['tipo']) ?><?= $p['bono'] ? ' (bono)' : '' ?>
                                                    · <span title="<?= $p['ts'] ? h(date('d/m/Y H:i', $p['ts'])) : '' ?>"><?= h(pf_hace($p['ts'])) ?></span>
                                                </small>
                                            </span>
                                            <span class="pf-rres">
                                                <em><?= $etq ?></em>
                                                <?php if ($neto_txt !== ''): ?><strong class="<?= $p['neto'] > 0 ? 'pos' : ($p['neto'] < 0 ? 'neg' : '') ?>"><?= h($neto_txt) ?></strong><?php endif; ?>
                                            </span>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php if (count($lista) > 8): ?>
                                <button type="button" class="pf-more" data-more>Ver más partidas <i class="bi bi-chevron-down"></i></button>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>
    <?php endforeach; ?>

    <!-- ===== Trofeos ===== -->
    <section class="pf-card pf-trophies">
        <div class="pf-card-h big">Trofeos de la pecera <span><?= $trofeos_ok ?> / <?= count($trofeos) ?></span></div>
        <div class="pf-tgrid">
            <?php foreach ($trofeos as $t): ?>
                <div class="pf-trophy <?= $t['ok'] ? 'ok' : '' ?>" title="<?= h($t['d']) ?>">
                    <span class="ico"><i class="bi <?= h($t['i']) ?>"></i></span>
                    <b><?= h($t['t']) ?></b>
                    <small><?= h($t['d']) ?></small>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- ===== Cuentas conectadas ===== -->
    <section class="pf-card pf-conns">
        <div class="pf-card-h big">Cuentas conectadas</div>
        <div class="pf-cgrid">
            <a class="pf-conn" href="<?= BASE_URL ?>/cuenta/steam.php">
                <i class="bi bi-steam"></i>
                <div><b>Steam</b><small><?= !empty($u['steam_id']) ? h($u['steam_id']) : 'Sin vincular' ?></small></div>
                <span><?= !empty($u['steam_id']) ? 'Ver' : 'Vincular' ?></span>
            </a>
            <a class="pf-conn" href="<?= BASE_URL ?>/cuenta/discord.php">
                <i class="bi bi-discord"></i>
                <div><b>Discord</b><small><?= !empty($u['discord_id']) ? '@' . h($u['discord_username'] ?? '') : 'Sin vincular' ?></small></div>
                <span><?= !empty($u['discord_id']) ? 'Ver' : 'Vincular' ?></span>
            </a>
        </div>
    </section>
</div>
</div>

<script src="<?= BASE_URL ?>/assets/js/perfil.js?v=<?= $v_js ?>"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
