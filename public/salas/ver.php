<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/veto_mapas.php';

$sala_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Redirigir ANTES de enviar cualquier HTML (el header ya imprime la página)
if ($sala_id <= 0) {
    redirigir('/index.php');
}

require_once __DIR__ . '/../../includes/header.php';

veto_procesar_timeout($pdo, $sala_id);   // CS2: si el tiempo de un ban se acabó, se banea al azar

// Obtener datos de la sala
$stmt = $pdo->prepare("
    SELECT s.*, u.nickname AS creador_nick, u.rol AS creador_rol, u.id AS creador_id_real 
    FROM salas s 
    JOIN usuarios u ON s.creador_id = u.id 
    WHERE s.id = ?
");
$stmt->execute([$sala_id]);
$sala = $stmt->fetch();

if (!$sala) {
    echo "<div class='container my-5 text-center text-white'><h3>Sala no encontrada.</h3><a href='" . BASE_URL . "/index.php' class='btn btn-primary mt-3'>Volver al Inicio</a></div>";
    require_once __DIR__ . '/../../includes/footer.php';
    exit;
}

$usuario_id = $_SESSION['usuario_id'] ?? 0;

// Obtener rol del usuario actual
$rol_usuario = 'usuario';
if ($usuario_id) {
    $stmt_rol = $pdo->prepare("SELECT rol FROM usuarios WHERE id = ?");
    $stmt_rol->execute([$usuario_id]);
    $rol_usuario = $stmt_rol->fetchColumn() ?: 'usuario';
}

$es_admin_o_creador = ($rol_usuario === 'admin' || $rol_usuario === 'mod' || $sala['creador_id_real'] == $usuario_id);

// Las acciones por jugador (capitán, reserva, expulsar) solo existen antes de iniciar la partida
$puede_editar_lista = $es_admin_o_creador && in_array($sala['estado'], ['esperando', 'llena'], true);

$es_l4d2 = (($sala['juego'] ?? '') === 'l4d2');
$nom_radiant = $es_l4d2 ? 'Superviviente' : 'Radiant';   // solo texto visible; los valores internos siguen siendo radiant/dire
$nom_dire    = $es_l4d2 ? 'Infectado' : 'Dire';
$max_slots = jugadores_por_sala($sala); // 10 en Dota/CS, 8 en L4D2

// Obtener todos los jugadores inscritos incluyendo tipo_slot y es_capitan
$stmt_jugadores = $pdo->prepare("
    SELECT u.id, u.nickname, u.avatar, u.rol, u.mmr_core, u.mmr_support, sj.id AS registro_id, sj.tipo_slot, sj.es_capitan, sj.listo, sj.draft_equipo
    FROM sala_jugadores sj 
    JOIN usuarios u ON sj.usuario_id = u.id 
    WHERE sj.sala_id = ?
    ORDER BY sj.id ASC
");
$stmt_jugadores->execute([$sala_id]);
$todos_jugadores = $stmt_jugadores->fetchAll();

// Separar en Titulares y Lista de Espera
$titulares = array_filter($todos_jugadores, function($j) {
    return ($j['tipo_slot'] ?? 'titular') === 'titular';
});
$titulares = array_values($titulares);

$lista_espera = array_filter($todos_jugadores, function($j) {
    return ($j['tipo_slot'] ?? 'titular') === 'reserva';
});
$lista_espera = array_values($lista_espera);

// Dividir titulares en Radiant (5) y Dire (5)
$mitad = $max_slots / 2;
$eq_sala        = equipos_de_sala($pdo, $sala_id);   // con draft, usa los equipos elegidos
$equipo_radiant = $eq_sala['radiant'];
$equipo_dire    = $eq_sala['dire'];
$pool_draft     = $eq_sala['pool'];                  // titulares aún sin equipo (solo durante el draft)

// MMR del equipo = suma del MMR de cada jugador que tiene
$mmr_radiant = array_sum(array_map('mmr_jugador', $equipo_radiant));
$mmr_dire    = array_sum(array_map('mmr_jugador', $equipo_dire));

$en_draft       = ($sala['estado'] === 'draft');
$draft_turno    = $sala['draft_turno'] ?? null;
$es_staff_sala  = in_array($rol_usuario, ['admin', 'mod'], true);

// Capitán al que le toca elegir
$capitan_turno_id = null;
$capitan_turno_nick = '';
if ($en_draft && $draft_turno) {
    foreach (array_merge($equipo_radiant, $equipo_dire) as $c) {
        if ($c['draft_equipo'] === $draft_turno && !empty($c['es_capitan'])) {
            $capitan_turno_id   = (int) $c['usuario_id'];
            $capitan_turno_nick = $c['nickname'];
        }
    }
}
$puede_elegir = $en_draft && $draft_turno && $usuario_id && ((int) $usuario_id === $capitan_turno_id || $es_staff_sala);

// Confirmaciones de "listo"
$listos = 0;
foreach ($titulares as $t) {
    if (!empty($t['listo'])) {
        $listos++;
    }
}
$mi_listo = false;
$soy_titular = false;
foreach ($todos_jugadores as $j) {
    if ((int) $j['id'] === (int) $usuario_id && ($j['tipo_slot'] ?? 'titular') === 'titular') {
        $soy_titular = true;
        $mi_listo = !empty($j['listo']);
    }
}

// ¿En qué equipo estoy y soy capitán? (para cambiarme de equipo o jalar jugadores)
$mi_equipo   = null;
$soy_capitan = false;
foreach ($equipo_radiant as $j) {
    if ((int) $j['usuario_id'] === (int) $usuario_id) { $mi_equipo = 'radiant'; $soy_capitan = !empty($j['es_capitan']); }
}
foreach ($equipo_dire as $j) {
    if ((int) $j['usuario_id'] === (int) $usuario_id) { $mi_equipo = 'dire'; $soy_capitan = !empty($j['es_capitan']); }
}
$equipos_editables = in_array($sala['estado'], ['esperando', 'llena'], true) && empty($eq_sala['draft']);
// Solo mueven jugadores: los capitanes designados (hacia su equipo) y los mods/admin (hacia cualquiera)
$puede_mover = $equipos_editables && ($es_staff_sala || ($soy_titular && $soy_capitan));

$total_titulares = count($titulares);
$total_espera = count($lista_espera);

// Verificar si el usuario ya está unido
$ya_unido = false;
$posicion_usuario = '';
foreach ($todos_jugadores as $j) {
    if ($j['id'] == $usuario_id) {
        $ya_unido = true;
        $posicion_usuario = (($j['tipo_slot'] ?? 'titular') === 'titular') ? 'Titular' : 'En Espera (Reserva)';
        break;
    }
}

// ===== CS2: nombres de equipo, mapa y helpers de render =====
$es_cs = (($sala['juego'] ?? '') === 'csgo');
if ($es_cs) {
    $nom_radiant = 'Equipo A';
    $nom_dire    = 'Equipo B';
}
$mapa_cs      = trim((string) ($sala['mapa'] ?? ''));               // clave del mapa elegido (dust2, mirage...), ver migracion_veto_mapas.sql
$mapa_nombre  = $mapa_cs !== '' ? veto_nombre_mapa($mapa_cs) : '';
$mapa_img_rel = '/assets/images/cs2/mapas/' . $mapa_cs . '.jpg';
$mapa_img_url = ($mapa_cs !== '' && is_file(__DIR__ . '/..' . $mapa_img_rel)) ? BASE_URL . $mapa_img_rel : '';

// Veto de mapas: capitanes se turnan para banear hasta que queda uno
$veto         = $es_cs ? veto_estado($pdo, $sala_id) : ['activo' => false, 'turno' => null, 'bans' => [], 'restantes' => [], 'segundos' => 0];
$veto_activo  = $veto['activo'];
$veto_turno   = $veto['turno'];
$bans_por_mapa = [];
foreach ($veto['bans'] as $b) { $bans_por_mapa[$b['mapa']] = $b; }
$cap_turno_id = 0; $cap_turno_nick = '';
if ($veto_activo) {
    foreach (array_merge($equipo_radiant, $equipo_dire) as $c) {
        if ($c['draft_equipo'] === $veto_turno && !empty($c['es_capitan'])) { $cap_turno_id = (int) $c['usuario_id']; $cap_turno_nick = $c['nickname']; }
    }
}
$puede_banear = $veto_activo && $usuario_id && ((int) $usuario_id === $cap_turno_id || $es_staff_sala);
$formato_cs   = 'MR12';
$total_bans_veto = count(veto_mapas_pool()) - 1;   // 6 mapas -> 5 bans

// Nivel 1-10 a partir del MMR (solo visual)
$nivel_cs = function (int $mmr): int {
    foreach ([500 => 1, 750 => 2, 900 => 3, 1050 => 4, 1200 => 5, 1350 => 6, 1530 => 7, 1750 => 8, 2000 => 9] as $tope => $n) {
        if ($mmr <= $tope) { return $n; }
    }
    return 10;
};

// Estado de la sala para el banner superior
$estado_cs = [
    'esperando'  => ['Esperando jugadores', 'abierta'],
    'llena'      => ['Sala llena · confirmando', 'abierta'],
    'draft'      => ['Draft de capitanes en curso', 'draft'],
    'en_juego'   => ['Partida en curso', 'vivo'],
    'finalizada' => ['Partida finalizada', 'fin'],
    'cancelada'  => ['Sala cancelada', 'fin'],
][$sala['estado']] ?? [ucfirst((string) $sala['estado']), 'abierta'];
if ($veto_activo) { $estado_cs = ['Veto de mapas en curso', 'draft']; }
?>

<style>
    /* ===== L4D2: escenas con personajes en la parte baja de cada equipo ===== */
    .card-marino-panel.equipo-l4d2 { position: relative; overflow: hidden; padding-bottom: 0; }
    .equipo-sobrev { border-color: #00d2ff !important; box-shadow: 0 0 0 1px rgba(0,210,255,.35), 0 0 22px rgba(0,210,255,.35), inset 0 0 28px rgba(0,210,255,.12); }
    .equipo-infect { border-color: #ff2a5f !important; box-shadow: 0 0 0 1px rgba(255,42,95,.35), 0 0 22px rgba(255,42,95,.4), inset 0 0 28px rgba(255,42,95,.14); }
    .escena-l4d2 {
        position: relative; height: 380px; margin: 8px -20px 0; overflow: hidden;
        background:
            repeating-linear-gradient(45deg, rgba(255,255,255,.018) 0 2px, transparent 2px 6px),
            radial-gradient(ellipse at 50% 100%, var(--neon-glow) 0%, transparent 65%),
            linear-gradient(180deg, transparent 0%, #050b14 70%);
    }
    .equipo-sobrev .escena-l4d2 { --neon: #00e5ff; --neon-glow: rgba(0,170,255,.38); }
    .equipo-infect .escena-l4d2 { --neon: #ff2a6d; --neon-glow: rgba(255,20,80,.42); }
    .escena-l4d2 .personaje {
        position: absolute; bottom: 36px; left: 50%; transform: translateX(-50%);
        height: 320px; width: auto; max-width: 96%; max-height: calc(100% - 44px); object-fit: contain; pointer-events: none;
        filter: drop-shadow(0 0 3px var(--neon)) drop-shadow(0 0 14px var(--neon));
    }
    .equipo-infect .personaje { height: 320px; }
    .escena-l4d2 .rotulo-neon {
        position: absolute; left: 0; right: 0; bottom: 8px; text-align: center;
        font-weight: 900; letter-spacing: .28em; font-size: 1.05rem; color: #fff;
        text-shadow: 0 0 4px var(--neon), 0 0 10px var(--neon), 0 0 22px var(--neon), 0 0 40px var(--neon);
        animation: neonPulso 2.6s ease-in-out infinite;
    }
    .escena-l4d2 .chispas {
        position: absolute; inset: 0; opacity: .9;
        background-image:
            radial-gradient(circle, var(--neon) 0 1.5px, transparent 2.5px),
            radial-gradient(circle, var(--neon) 0 1px, transparent 2px),
            radial-gradient(circle, #fff 0 .8px, transparent 1.6px);
        background-size: 90px 120px, 140px 170px, 210px 260px;
        background-position: 10px 0, 60px 40px, 30px 90px;
        animation: chispasVuelo 7s linear infinite;
        filter: drop-shadow(0 0 4px var(--neon));
    }
    .equipo-infect .chispas { animation-duration: 5s; }
    @keyframes chispasVuelo { from { background-position: 10px 0, 60px 40px, 30px 90px; } to { background-position: 40px -120px, 100px -170px, 60px -260px; } }
    @keyframes neonPulso { 0%,100% { opacity: 1; } 50% { opacity: .78; } }
    @media (prefers-reduced-motion: reduce) { .escena-l4d2 .chispas, .escena-l4d2 .rotulo-neon { animation: none; } }
    .card-marino-panel {
        background: linear-gradient(145deg, #0b1726, #07121f);
        border: 1px solid #1e3a5f;
        border-radius: 10px;
        padding: 20px;
        margin-bottom: 20px;
    }
    .slot-jugador-activo {
        background-color: #0e1e32;
        border: 1px solid #00d2ff;
        border-radius: 8px;
        padding: 8px 12px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-bottom: 8px;
    }
    .slot-espera-activo {
        background-color: #12190e;
        border: 1px solid #ffc107;
        border-radius: 8px;
        padding: 8px 12px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-bottom: 8px;
    }
    .slot-vacio {
        background-color: #060d16;
        border: 2px dashed #1e3a5f;
        border-radius: 8px;
        padding: 8px 12px;
        color: #64748b;
        font-size: 0.85rem;
        margin-bottom: 8px;
    }
    .avatar-jugador {
        width: 36px;
        height: 36px;
        border-radius: 6px;
        object-fit: cover;
        border: 1px solid #00d2ff;
    }
    .text-gold { color: #ffc107 !important; }
    .text-cyan { color: #00d2ff !important; }
    .texto-secundario { color: #94a3b8 !important; }

    /* Estilos para el menú desplegable de 3 puntos */
    .btn-action-dots {
        background: transparent;
        border: none;
        color: #94a3b8;
        font-size: 1.1rem;
        padding: 2px 8px;
        border-radius: 4px;
        transition: all 0.2s ease;
    }
    .btn-action-dots:hover, .btn-action-dots:focus {
        color: #00d2ff;
        background-color: rgba(0, 210, 255, 0.1);
    }
    .dropdown-menu-dark {
        background-color: #07121f;
        border: 1px solid #1e3a5f;
        box-shadow: 0 5px 15px rgba(0,0,0,0.5);
    }
    .dropdown-item {
        color: #e2e8f0;
        font-size: 0.85rem;
    }
    .dropdown-item:hover {
        background-color: #0e1e32;
        color: #00d2ff;
    }

    /* ===================== CS2: sala de equipos ===================== */
    .cs-sala { --ct: #6ea8ff; --ct-bg: rgba(110,168,255,.14); --tt: #f4b942; --tt-bg: rgba(244,185,66,.14); --linea: #1e3a5f; margin-bottom: 20px; }
    .cs-estado { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 12px 18px; border-radius: 12px; border: 1px solid var(--linea); background: #0b1726; margin-bottom: 16px; }
    .cs-estado .punto { width: 10px; height: 10px; border-radius: 50%; background: #64748b; flex: none; }
    .cs-estado.vivo { border-color: rgba(255,80,80,.45); background: rgba(255,60,60,.08); }
    .cs-estado.vivo .punto { background: #ff5050; box-shadow: 0 0 0 4px rgba(255,80,80,.2); }
    .cs-estado.draft { border-color: rgba(255,193,7,.5); }
    .cs-estado.draft .punto { background: #ffc107; }
    .cs-estado.abierta .punto { background: #20d67b; }
    .cs-estado b { color: #fff; }
    .cs-estado span.meta { color: #94a3b8; }

    .cs-grid { display: grid; grid-template-columns: minmax(0,1fr) minmax(0,1.15fr) minmax(0,1fr); gap: 16px; align-items: start; }
    @media (max-width: 991.98px) {
        .cs-grid { grid-template-columns: 1fr; }
        .cs-centro { order: -1; }
    }

    .cs-equipo { position: relative; overflow: hidden; border: 1px solid var(--linea); border-radius: 14px; background: linear-gradient(160deg, #0d1b2d 0%, #07121f 100%); }
    .cs-equipo.lado-ct { --c: var(--ct); --cbg: var(--ct-bg); }
    .cs-equipo.lado-tt { --c: var(--tt); --cbg: var(--tt-bg); }
    .cs-equipo-cab { display: flex; align-items: center; gap: 8px; padding: 14px 16px; border-bottom: 1px solid var(--linea); }
    .cs-equipo-cab h5 { margin: 0; color: #fff; font-weight: 700; font-size: 1rem; }
    .cs-chip { font-size: .68rem; font-weight: 800; padding: 3px 9px; border-radius: 999px; background: var(--cbg); color: var(--c); }
    .cs-chip.tuyo { background: #fff; color: #07121f; }
    .cs-elo { margin-left: auto; color: #94a3b8; font-size: .8rem; }
    .cs-elo b { color: #fff; font-variant-numeric: tabular-nums; }

    .cs-jugador { display: flex; align-items: center; gap: 12px; padding: 10px 16px; border-bottom: 1px solid rgba(30,58,95,.55); min-height: 50px; }
    .cs-jugador.yo { background: var(--cbg); }
    .cs-jugador.yo .cs-nick { font-weight: 800; }
    .cs-nivel { width: 28px; height: 28px; border-radius: 50%; display: inline-grid; place-items: center; font-size: .8rem; font-weight: 700; border: 2px solid; flex: none; }
    .cs-nivel.n1,.cs-nivel.n2,.cs-nivel.n3,.cs-nivel.n4 { color: #3ddc84; border-color: #3ddc84; }
    .cs-nivel.n5,.cs-nivel.n6 { color: #f4c542; border-color: #f4c542; }
    .cs-nivel.n7,.cs-nivel.n8 { color: #ff8a3d; border-color: #ff8a3d; }
    .cs-nivel.n9,.cs-nivel.n10 { color: #ff4d5e; border-color: #ff4d5e; }
    .cs-nick { color: #e2e8f0; font-weight: 600; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .cs-corona { color: #f4f4f4; font-size: .95rem; flex: none; }
    .cs-listo { font-size: .8rem; flex: none; }
    .cs-mmr { margin-left: auto; color: #8a97ab; font-size: .8rem; font-variant-numeric: tabular-nums; flex: none; }
    .cs-mover { margin-left: auto; flex: none; }
    .cs-mover + .cs-mmr { margin-left: 8px; }
    .cs-vacio { display: flex; align-items: center; gap: 10px; padding: 10px 16px; min-height: 50px; color: #5b6b82; font-size: .85rem; border-bottom: 1px dashed rgba(30,58,95,.8); }
    .cs-vacio i { font-size: 1rem; }

    .cs-escena { position: relative; height: 210px; background: radial-gradient(ellipse at 50% 100%, var(--cbg) 0%, transparent 70%); }
    .cs-escena img { position: absolute; left: 50%; bottom: 0; transform: translateX(-50%); height: 100%; width: auto; max-width: 100%; object-fit: contain; object-position: bottom; pointer-events: none; filter: drop-shadow(0 0 14px var(--cbg)); }
    .cs-escena::after { content: ''; position: absolute; inset: auto 0 0 0; height: 40%; background: linear-gradient(180deg, transparent, #07121f); }

    .cs-centro { border: 1px solid var(--linea); border-radius: 14px; background: #0b1726; padding: 14px; }
    .cs-mapa { position: relative; height: 240px; border-radius: 10px; overflow: hidden; display: flex; flex-direction: column; justify-content: flex-end; padding: 18px 20px;
        background: linear-gradient(180deg, rgba(7,18,31,0) 25%, rgba(7,18,31,.88) 100%),
                    radial-gradient(ellipse at 30% 20%, #3b4f6b 0%, #1b2a40 55%, #0e1826 100%); background-size: cover; background-position: center; }
    .cs-mapa .etq { color: #b9c4d4; font-size: .78rem; }
    .cs-mapa .nombre { color: #fff; font-size: 2.3rem; font-weight: 300; line-height: 1.05; }
    .cs-mapa .nombre.sin { font-size: 1.4rem; color: #cbd5e1; }
    .cs-datos { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; padding: 16px 6px 4px; }
    .cs-datos small { display: block; color: #8a97ab; font-size: .75rem; margin-bottom: 2px; }
    .cs-datos strong { font-size: 1.05rem; font-weight: 700; }
    .cs-datos .a { color: var(--ct); } .cs-datos .b { color: var(--tt); } .cs-datos .f { color: #fff; }
    .cs-acceso { margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--linea); display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; color: #94a3b8; font-size: .85rem; }
    .cs-acceso b { color: #fff; }

    /* --- CS2: veto de mapas --- */
    .cs-equipo.turno-ban { border-color: var(--c); box-shadow: 0 0 0 1px var(--c), 0 0 26px var(--cbg); }
    .cs-chip.turno { background: var(--c); color: #07121f; }
    .cs-veto-cab { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; }
    .cs-veto-cab .tit { color: #fff; font-weight: 700; font-size: 1.05rem; line-height: 1.2; }
    .cs-veto-cab .sub { color: #94a3b8; font-size: .8rem; }
    .cs-veto-cab .sub b { color: var(--c-turno, #fff); }
    .cs-reloj { margin-left: auto; min-width: 64px; text-align: center; font-size: 1.6rem; font-weight: 700; font-variant-numeric: tabular-nums; color: var(--c-turno, #fff); border: 2px solid var(--c-turno, #fff); border-radius: 12px; padding: 2px 10px; }
    .cs-reloj.urge { color: #ff5050; border-color: #ff5050; animation: csLatido 1s ease-in-out infinite; }
    @keyframes csLatido { 50% { opacity: .55; } }
    .cs-barra { height: 4px; border-radius: 4px; background: #14263d; overflow: hidden; margin-bottom: 14px; }
    .cs-barra i { display: block; height: 100%; width: 100%; background: var(--c-turno, #fff); transform-origin: left; }
    .cs-tiles { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
    .cs-tile { position: relative; display: block; width: 100%; padding: 0; border: 2px solid transparent; border-radius: 10px; overflow: hidden; aspect-ratio: 16 / 10; background: #0e1826 center / cover no-repeat; text-align: left; cursor: default; }
    .cs-tile .nom { position: absolute; left: 0; right: 0; bottom: 0; padding: 22px 12px 8px; color: #fff; font-size: 1.05rem; font-weight: 600; background: linear-gradient(180deg, transparent, rgba(5,11,20,.9)); }
    .cs-tile .accion { position: absolute; top: 8px; right: 8px; font-size: .72rem; font-weight: 800; padding: 3px 9px; border-radius: 999px; background: #ff4d5e; color: #fff; opacity: 0; transition: opacity .15s; }
    button.cs-tile { cursor: pointer; }
    button.cs-tile:hover, button.cs-tile:focus-visible { border-color: #ff4d5e; outline: none; }
    button.cs-tile:hover .accion, button.cs-tile:focus-visible .accion { opacity: 1; }
    .cs-tile.baneado .nom { text-decoration: line-through; color: #cbd5e1; }
    .cs-tile .marca { position: absolute; inset: 0; display: none; place-items: center; -webkit-backdrop-filter: grayscale(1) brightness(.45); backdrop-filter: grayscale(1) brightness(.45); }
    .cs-tile.baneado .marca { display: grid; }
    .cs-tile .marca span { font-size: .78rem; font-weight: 800; padding: 4px 12px; border-radius: 999px; background: rgba(5,11,20,.85); color: #fff; border: 1px solid currentColor; }
    .cs-tile .marca .ct { color: var(--ct); } .cs-tile .marca .tt { color: var(--tt); }
    .cs-veto-pie { margin-top: 12px; color: #94a3b8; font-size: .8rem; }
    .cs-veto-pie b { color: #fff; }
    .visualmente-oculto { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
    @media (prefers-reduced-motion: reduce) { .cs-reloj.urge { animation: none; } }
</style>

<div class="container my-4">

    <?php if (isset($_GET['msg'])): ?>
        <div class="alert alert-info bg-dark text-white border-secondary mb-4" role="alert">
            <?= htmlspecialchars($_GET['msg']) ?>
        </div>
    <?php endif; ?>

    <?php if ($es_cs):
        $render_equipo_cs = function (string $lado, array $equipo, int $mmr_eq, string $contrario) use ($veto_turno, $mitad, $nivel_cs, $puede_mover, $soy_capitan, $es_staff_sala, $mi_equipo, $usuario_id, $sala, $nom_radiant, $nom_dire, $equipo_radiant, $equipo_dire, $es_cs) {
            $es_ct  = ($lado === 'radiant');
            $nom    = $es_ct ? $nom_radiant : $nom_dire;
            $nom_c  = $es_ct ? $nom_dire : $nom_radiant;
            $otro   = $es_ct ? $equipo_dire : $equipo_radiant;
            $abierto = in_array($sala['estado'], ['esperando', 'llena'], true);
            ?>
            <section class="cs-equipo <?= $es_ct ? 'lado-ct' : 'lado-tt' ?><?= $veto_turno === $lado ? ' turno-ban' : '' ?>">
                <div class="cs-equipo-cab">
                    <h5><?= $nom ?></h5>
                    <span class="cs-chip"><?= $es_ct ? 'CT' : 'TT' ?></span>
                    <?php if ($mi_equipo === $lado): ?><span class="cs-chip tuyo">TU EQUIPO</span><?php endif; ?>
                    <?php if ($veto_turno === $lado): ?><span class="cs-chip turno">BANEA</span><?php endif; ?>
                    <span class="cs-elo">Elo <b><?= number_format($mmr_eq) ?></b> · <?= count($equipo) ?>/<?= $mitad ?></span>
                </div>
                <?php for ($i = 0; $i < $mitad; $i++): ?>
                    <?php if (isset($equipo[$i])): $j = $equipo[$i]; $m = mmr_jugador($j); $lv = $nivel_cs($m); ?>
                        <div class="cs-jugador<?= ((int) $j['usuario_id'] === (int) $usuario_id) ? ' yo' : '' ?>">
                            <span class="cs-nivel n<?= $lv ?>" title="Nivel <?= $lv ?>"><?= $lv ?></span>
                            <span class="cs-nick"><?= htmlspecialchars($j['nickname']) ?></span>
                            <?php if (!empty($j['es_capitan'])): ?><i class="bi bi-gem cs-corona" title="Capitán"></i><?php endif; ?>
                            <?php if ($abierto): ?><span class="cs-listo" title="<?= !empty($j['listo']) ? 'Listo' : 'Sin confirmar' ?>"><?= !empty($j['listo']) ? '✅' : '⏳' ?></span><?php endif; ?>
                            <?php if ($puede_mover && empty($j['es_capitan']) && count($otro) < $mitad && ($es_staff_sala || $mi_equipo === $contrario)): ?>
                                <form action="elegir_equipo.php" method="POST" class="m-0 cs-mover">
                                    <?= csrf_campo() ?>
                                    <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                                    <input type="hidden" name="usuario_id" value="<?= $j['usuario_id'] ?>">
                                    <input type="hidden" name="equipo" value="<?= $contrario ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-warning py-0 px-2 fw-bold" title="Llevar a <?= $nom_c ?>"><?= $soy_capitan ? '🧲 Jalar' : '➡️ ' . $nom_c ?></button>
                                </form>
                            <?php endif; ?>
                            <span class="cs-mmr"><?= number_format($m) ?></span>
                        </div>
                    <?php else: ?>
                        <div class="cs-vacio"><i class="bi bi-dash-circle"></i> Slot disponible</div>
                    <?php endif; ?>
                <?php endfor; ?>
                <div class="cs-escena" aria-hidden="true">
                    <img src="<?= BASE_URL ?>/assets/images/cs2/<?= $es_ct ? 'ct' : 'tt' ?>.png" alt="" loading="lazy">
                </div>
            </section>
            <?php
        };
    ?>
    <div class="cs-sala">
        <div class="cs-estado <?= $estado_cs[1] ?>">
            <span class="punto"></span>
            <b><?= h($estado_cs[0]) ?></b>
            <span class="meta"><?= $mapa_cs !== '' ? h($mapa_nombre) . ' · ' : '' ?><?= $formato_cs ?> · Sala #<?= (int) $sala['id'] ?></span>
        </div>
        <div class="cs-grid">
            <?php $render_equipo_cs('radiant', $equipo_radiant, $mmr_radiant, 'dire'); ?>

            <div class="cs-centro"<?= $veto_activo ? ' style="--c-turno: ' . ($veto_turno === 'radiant' ? 'var(--ct)' : 'var(--tt)') . ';"' : '' ?>>
                <?php if ($veto_activo): ?>
                    <div class="cs-veto-cab">
                        <div>
                            <div class="tit">Veto de mapas</div>
                            <div class="sub">Banea <b><?= $veto_turno === 'radiant' ? 'Equipo A (CT)' : 'Equipo B (TT)' ?></b><?= $cap_turno_nick !== '' ? ' · ' . h($cap_turno_nick) : '' ?> · ban <?= count($veto['bans']) + 1 ?> de <?= $total_bans_veto ?></div>
                        </div>
                        <div class="cs-reloj" id="cs-reloj" data-seg="<?= (int) $veto['segundos'] ?>" data-total="<?= (int) VETO_SEGUNDOS ?>" role="timer" aria-live="off"><?= (int) $veto['segundos'] ?></div>
                    </div>
                    <div class="cs-barra"><i id="cs-barra"></i></div>
                <?php endif; ?>

                <?php if ($veto_activo || ($bans_por_mapa && $mapa_cs === '')): ?>
                    <div class="cs-tiles">
                        <?php foreach (veto_mapas_pool() as $clave => $nombre):
                            $ban = $bans_por_mapa[$clave] ?? null;
                            $clic = $puede_banear && !$ban;
                            $img = BASE_URL . '/assets/images/cs2/mapas/' . $clave . '.jpg';
                            $inner = '<span class="nom">' . h($nombre) . '</span>'
                                   . ($clic ? '<span class="accion">Banear</span>' : '')
                                   . ($ban ? '<span class="marca"><span class="' . ($ban['equipo'] === 'radiant' ? 'ct' : 'tt') . '">BAN ' . (int) $ban['orden'] . ' · ' . ($ban['equipo'] === 'radiant' ? 'A' : 'B') . (!empty($ban['automatico']) ? ' · auto' : '') . '</span></span>' : '');
                            $estilo = 'background-image:url(\'' . h($img) . '\');';
                        ?>
                            <?php if ($clic): ?>
                                <form action="banear_mapa.php" method="POST" class="m-0" onsubmit="return confirm('¿Banear <?= h($nombre) ?>?');">
                                    <?= csrf_campo() ?>
                                    <input type="hidden" name="sala_id" value="<?= (int) $sala['id'] ?>">
                                    <input type="hidden" name="mapa" value="<?= h($clave) ?>">
                                    <button type="submit" class="cs-tile" style="<?= $estilo ?>" aria-label="Banear <?= h($nombre) ?>"><?= $inner ?></button>
                                </form>
                            <?php else: ?>
                                <div class="cs-tile<?= $ban ? ' baneado' : '' ?>" style="<?= $estilo ?>"><?= $inner ?></div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                    <div class="cs-veto-pie">
                        <?php if ($puede_banear): ?>
                            <?= ((int) $usuario_id === $cap_turno_id) ? '<b>Es tu turno:</b> elige el mapa que NO quieres jugar.' : 'Estás baneando como admin/mod por el capitán.' ?>
                        <?php elseif ($veto_activo): ?>
                            Esperando al capitán. Si se acaba el tiempo, se banea un mapa al azar.
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="cs-mapa"<?= $mapa_img_url ? ' style="background-image: linear-gradient(180deg, rgba(7,18,31,0) 35%, rgba(7,18,31,.88) 100%), url(\'' . h($mapa_img_url) . '\');"' : '' ?>>
                        <span class="etq"><?= $bans_por_mapa ? 'Mapa elegido en el veto' : 'Mapa' ?></span>
                        <span class="nombre<?= $mapa_cs === '' ? ' sin' : '' ?>"><?= $mapa_cs !== '' ? h($mapa_nombre) : 'Por definir' ?></span>
                    </div>
                <?php endif; ?>
                <div class="cs-datos">
                    <div><small>Equipo A</small><strong class="a">Empieza CT</strong></div>
                    <div><small>Equipo B</small><strong class="b">Empieza TT</strong></div>
                    <div><small>Formato</small><strong class="f"><?= $formato_cs ?></strong></div>
                </div>
                <div class="cs-acceso">
                    <span><?= sala_es_gratis($sala) ? 'Sala amistosa · <b>entrada gratis</b>' : 'Entrada <b>S/ ' . number_format($sala['monto_apuesta'], 2) . '</b> · premio por ganador <b>S/ ' . number_format(premio_estimado_sala($sala), 2) . '</b>' ?></span>
                    <span><?= $listos ?>/<?= $max_slots ?> listos</span>
                </div>
            </div>

            <?php $render_equipo_cs('dire', $equipo_dire, $mmr_dire, 'radiant'); ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="row">
        
        <!-- COLUMNA IZQUIERDA -->
        <div class="col-lg-8">
            
            <!-- Paneles Radiant y Dire (Dota 2 / L4D2) -->
            <?php if (!$es_cs): ?>
            <div class="row mb-3">
                <div class="col-md-6 mb-3 mb-md-0">
                    <div class="card-marino-panel border-success h-100<?= $es_l4d2 ? ' equipo-l4d2 equipo-sobrev' : '' ?>">
                        <h5 class="text-success fw-bold d-flex justify-content-between mb-3">
                            <span>🟢 <?= $nom_radiant ?></span>
                            <span class="fs-6 texto-secundario"><span class="text-gold">MMR <?= number_format($mmr_radiant) ?></span> · <?= count($equipo_radiant) ?>/<?= $mitad ?></span>
                        </h5>
                        <div class="d-flex flex-column">
                            <?php for ($i = 0; $i < $mitad; $i++): ?>
                                <?php if (isset($equipo_radiant[$i])): $j = $equipo_radiant[$i]; ?>
                                    <div class="slot-jugador-activo mb-2">
                                        <div class="d-flex align-items-center gap-2 overflow-hidden">
                                            <img src="<?= htmlspecialchars($j['avatar'] ?: '../assets/images/default_avatar.jpg') ?>" class="avatar-jugador">
                                            <div class="overflow-hidden">
                                                <div class="text-white fw-bold text-truncate d-flex align-items-center gap-2">
                                                    <?= htmlspecialchars($j['nickname']) ?>
                                                    <?php if (!empty($j['es_capitan'])): ?>
                                                        <span class="badge bg-warning text-dark" style="font-size: 0.6rem;">👑 CAPITÁN</span>
                                                    <?php endif; ?>
                                                </div>
                                                <small class="texto-secundario"><?= $nom_radiant ?> #<?= $i + 1 ?> · MMR <?= number_format(mmr_jugador($j)) ?></small>
                                            </div>
                                        </div>
                                        <?php if ($puede_mover && empty($j['es_capitan']) && count($equipo_dire) < $mitad && ($es_staff_sala || $mi_equipo === 'dire')): ?>
                                            <form action="elegir_equipo.php" method="POST" class="m-0">
                                                <?= csrf_campo() ?>
                                                <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                                                <input type="hidden" name="usuario_id" value="<?= $j['usuario_id'] ?>">
                                                <input type="hidden" name="equipo" value="dire">
                                                <button type="submit" class="btn btn-sm btn-outline-warning fw-bold" title="Llevar a <?= $nom_dire ?>"><?= $soy_capitan ? '🧲 Jalar' : '➡️ A ' . $nom_dire ?></button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="slot-vacio mb-2"><i class="bi bi-dash-circle"></i> Slot disponible</div>
                                <?php endif; ?>
                            <?php endfor; ?>
                        </div>
                        <?php if ($es_l4d2): ?>
                        <div class="escena-l4d2" aria-hidden="true">
                            <div class="chispas"></div>
                            <img src="<?= BASE_URL ?>/assets/images/l4d2/nick.png" alt="" class="personaje" loading="lazy">
                            <div class="rotulo-neon">SUPERVIVIENTE</div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="card-marino-panel border-danger h-100<?= $es_l4d2 ? ' equipo-l4d2 equipo-infect' : '' ?>">
                        <h5 class="text-danger fw-bold d-flex justify-content-between mb-3">
                            <span>🔴 <?= $nom_dire ?></span>
                            <span class="fs-6 texto-secundario"><span class="text-gold">MMR <?= number_format($mmr_dire) ?></span> · <?= count($equipo_dire) ?>/<?= $mitad ?></span>
                        </h5>
                        <div class="d-flex flex-column">
                            <?php for ($i = 0; $i < $mitad; $i++): ?>
                                <?php if (isset($equipo_dire[$i])): $j = $equipo_dire[$i]; ?>
                                    <div class="slot-jugador-activo mb-2">
                                        <div class="d-flex align-items-center gap-2 overflow-hidden">
                                            <img src="<?= htmlspecialchars($j['avatar'] ?: '../assets/images/default_avatar.jpg') ?>" class="avatar-jugador">
                                            <div class="overflow-hidden">
                                                <div class="text-white fw-bold text-truncate d-flex align-items-center gap-2">
                                                    <?= htmlspecialchars($j['nickname']) ?>
                                                    <?php if (!empty($j['es_capitan'])): ?>
                                                        <span class="badge bg-warning text-dark" style="font-size: 0.6rem;">👑 CAPITÁN</span>
                                                    <?php endif; ?>
                                                </div>
                                                <small class="texto-secundario"><?= $nom_dire ?> #<?= $i + 1 ?> · MMR <?= number_format(mmr_jugador($j)) ?></small>
                                            </div>
                                        </div>
                                        <?php if ($puede_mover && empty($j['es_capitan']) && count($equipo_radiant) < $mitad && ($es_staff_sala || $mi_equipo === 'radiant')): ?>
                                            <form action="elegir_equipo.php" method="POST" class="m-0">
                                                <?= csrf_campo() ?>
                                                <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                                                <input type="hidden" name="usuario_id" value="<?= $j['usuario_id'] ?>">
                                                <input type="hidden" name="equipo" value="radiant">
                                                <button type="submit" class="btn btn-sm btn-outline-warning fw-bold" title="Llevar a <?= $nom_radiant ?>"><?= $soy_capitan ? '🧲 Jalar' : '➡️ A ' . $nom_radiant ?></button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="slot-vacio mb-2"><i class="bi bi-dash-circle"></i> Slot disponible</div>
                                <?php endif; ?>
                            <?php endfor; ?>
                        </div>
                        <?php if ($es_l4d2): ?>
                        <div class="escena-l4d2" aria-hidden="true">
                            <div class="chispas"></div>
                            <img src="<?= BASE_URL ?>/assets/images/l4d2/tank.png" alt="" class="personaje" loading="lazy">
                            <div class="rotulo-neon">INFECTADO</div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if (in_array($sala['estado'], ['esperando', 'llena'], true)): ?>
            <!-- Confirmación de jugadores listos -->
            <div class="card-marino-panel">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
                    <h6 class="text-cyan fw-bold mb-0">✅ Confirmación de jugadores
                        <span class="badge <?= ($listos === $max_slots) ? 'bg-success' : 'bg-secondary' ?> ms-2"><?= $listos ?>/<?= $max_slots ?> listos</span>
                    </h6>
                    <?php if ($soy_titular): ?>
                        <form action="listo.php" method="POST" class="m-0">
                            <?= csrf_campo() ?>
                            <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                            <input type="hidden" name="valor" value="<?= $mi_listo ? '0' : '1' ?>">
                            <?php if ($mi_listo): ?>
                                <button type="submit" class="btn btn-outline-secondary fw-bold px-3 py-2">Quitar mi confirmación</button>
                            <?php else: ?>
                                <button type="submit" class="btn btn-success fw-bold px-4 py-2 shadow">✋ ¡Estoy listo!</button>
                            <?php endif; ?>
                        </form>
                    <?php endif; ?>
                </div>
                <div class="row g-2">
                    <?php if (!$titulares): ?>
                        <div class="col-12 texto-secundario small">Aún no hay titulares.</div>
                    <?php endif; ?>
                    <?php foreach ($titulares as $t): ?>
                        <div class="col-6 col-md-4">
                            <div class="d-flex align-items-center gap-2 small <?= !empty($t['listo']) ? 'text-success' : 'texto-secundario' ?>">
                                <span><?= !empty($t['listo']) ? '✅' : '⏳' ?></span>
                                <span class="text-truncate"><?= htmlspecialchars($t['nickname']) ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="texto-secundario small mt-3">
                    Cuando los <?= $max_slots ?> titulares estén listos y haya 2 capitanes, el organizador abre el draft de equipos.
                </div>
            </div>
            <?php endif; ?>

            <?php if ($en_draft): ?>
            <!-- Draft de capitanes -->
            <div class="card-marino-panel" style="border-color:#ffc107;">
                <h5 class="text-gold fw-bold mb-3">🎯 Draft de capitanes</h5>

                <?php if ($draft_turno): ?>
                    <div class="alert alert-warning bg-dark border-warning text-white mb-3">
                        Turno de <strong><?= htmlspecialchars($capitan_turno_nick) ?></strong>
                        (<?= $draft_turno === 'radiant' ? '🟢 ' . $nom_radiant : '🔴 ' . $nom_dire ?>) — elige a un jugador.
                        <?php if ($puede_elegir && (int) $usuario_id !== $capitan_turno_id): ?>
                            <span class="texto-secundario small d-block">Estás eligiendo como admin/mod por el capitán.</span>
                        <?php elseif ($puede_elegir): ?>
                            <span class="d-block fw-bold text-gold">¡Es tu turno!</span>
                        <?php endif; ?>
                    </div>

                    <div class="row g-2">
                        <?php foreach ($pool_draft as $p): ?>
                            <div class="col-md-6">
                                <div class="slot-jugador-activo mb-0">
                                    <div class="d-flex align-items-center gap-2 overflow-hidden">
                                        <img src="<?= htmlspecialchars($p['avatar'] ?: '../assets/images/default_avatar.jpg') ?>" class="avatar-jugador">
                                        <div class="overflow-hidden">
                                            <div class="text-white fw-bold text-truncate"><?= htmlspecialchars($p['nickname']) ?></div>
                                            <small class="text-gold">MMR <?= number_format(mmr_jugador($p)) ?></small>
                                        </div>
                                    </div>
                                    <?php if ($puede_elegir): ?>
                                        <form action="elegir_jugador.php" method="POST" class="m-0">
                                            <?= csrf_campo() ?>
                                            <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                                            <input type="hidden" name="usuario_id" value="<?= (int) $p['usuario_id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-success fw-bold">Elegir</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="alert alert-success bg-dark border-success text-white mb-0">
                        ✅ Draft terminado. Equipos listos:
                        <span class="text-success fw-bold"><?= $nom_radiant ?> MMR <?= number_format($mmr_radiant) ?></span> vs
                        <span class="text-danger fw-bold"><?= $nom_dire ?> MMR <?= number_format($mmr_dire) ?></span>.
                        <?= $veto_activo ? 'Ahora los capitanes banean mapas.' : 'El organizador ya puede iniciar la partida.' ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Panel de Moderación y Acciones de Sala -->
            <div class="card-marino-panel">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                    <div>
                        <h6 class="text-cyan fw-bold mb-1">Organizador / Moderador en sala</h6>
                        <span class="badge bg-dark border border-secondary text-white p-2 d-flex align-items-center gap-2 mt-2">
                            <i class="bi bi-shield-fill-check text-cyan"></i> 
                            <?= htmlspecialchars($sala['creador_nick']) ?>
                            <span class="badge bg-primary text-white" style="font-size: 0.65rem;">MODERADOR</span>
                        </span>
                    </div>

                    <?php if ($es_admin_o_creador && in_array($sala['estado'], ['esperando', 'llena', 'draft', 'en_juego'], true)): ?>
                        <div class="d-flex align-items-center gap-2 flex-wrap">

                            <?php if (in_array($sala['estado'], ['esperando', 'llena'], true)): ?>
                                <!-- Abrir el draft de capitanes (10 listos + 2 capitanes) -->
                                <form action="iniciar_draft.php" method="POST" class="m-0" onsubmit="return confirm('¿Iniciar el draft de capitanes?');">
                                    <?= csrf_campo() ?>
                                    <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                                    <button type="submit" class="btn btn-success fw-bold px-3 py-2 shadow" style="background: linear-gradient(135deg, #00f2fe, #00ffcc); color: #000; border: none;">
                                        🎯 Iniciar Draft
                                    </button>
                                </form>

                                <?php if ($es_staff_sala): ?>
                                    <!-- Solo admin/mod: iniciar sin draft (equipos por orden de llegada) -->
                                    <form action="iniciar_sala.php" method="POST" class="m-0" onsubmit="return confirm('¿Iniciar SIN draft? Los equipos serán por orden de llegada.');">
                                        <?= csrf_campo() ?>
                                        <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                                        <input type="hidden" name="accion" value="iniciar">
                                        <button type="submit" class="btn btn-outline-info fw-bold px-3 py-2">🚀 Iniciar sin draft</button>
                                    </form>
                                <?php endif; ?>
                            <?php elseif ($sala['estado'] === 'draft'): ?>
                                <?php if (empty($draft_turno) && $veto_activo): ?>
                                    <button type="button" class="btn btn-outline-secondary fw-bold px-3 py-2" disabled>⏳ Esperando el veto de mapas</button>
                                <?php elseif (empty($draft_turno)): ?>
                                    <!-- Draft terminado: iniciar la partida y mover a Discord -->
                                    <form action="iniciar_sala.php" method="POST" class="m-0" onsubmit="return confirm('¿Iniciar la partida y mover a los jugadores a sus canales de Discord?');">
                                        <?= csrf_campo() ?>
                                        <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                                        <input type="hidden" name="accion" value="iniciar">
                                        <button type="submit" class="btn btn-success fw-bold px-3 py-2 shadow" style="background: linear-gradient(135deg, #00f2fe, #00ffcc); color: #000; border: none;">
                                            🚀 Iniciar Partida y Mover a Discord
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <form action="cancelar_draft.php" method="POST" class="m-0" onsubmit="return confirm('¿Cancelar el draft? Todos deberán confirmar listo otra vez.');">
                                    <?= csrf_campo() ?>
                                    <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                                    <button type="submit" class="btn btn-outline-warning fw-bold px-3 py-2">↩ Cancelar draft</button>
                                </form>
                            <?php else: ?>
                                <!-- Partida en juego: reintentar mover a quienes no estaban en voz -->
                                <form action="iniciar_sala.php" method="POST" class="m-0">
                                    <?= csrf_campo() ?>
                                    <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                                    <input type="hidden" name="accion" value="mover">
                                    <button type="submit" class="btn btn-outline-info fw-bold px-3 py-2">
                                        <i class="bi bi-discord me-1"></i> Mover de nuevo a Discord
                                    </button>
                                </form>

                                <!-- Regresar a todos al lobby (no paga premios; eso lo hace el admin) -->
                                <form action="finalizar_sala.php" method="POST" class="m-0" onsubmit="return confirm('¿Devolver a todos los jugadores al lobby de Discord?');">
                                    <?= csrf_campo() ?>
                                    <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                                    <button type="submit" class="btn btn-outline-warning fw-bold px-3 py-2">
                                        🏁 Regresar al Lobby
                                    </button>
                                </form>
                            <?php endif; ?>

                            <?php if (!in_array($sala['estado'], ['draft', 'en_juego'], true) || $es_staff_sala): ?>
                                <!-- Cancelar sala y reembolsar a todos -->
                                <form action="eliminar_sala.php" method="POST" class="m-0" onsubmit="return confirm('¿Estás seguro de eliminar esta sala? Se reembolsará el dinero a todos los inscritos.');">
                                    <?= csrf_campo() ?>
                                    <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                                    <button type="submit" class="btn btn-outline-danger fw-bold px-3 py-2">
                                        <i class="bi bi-trash-fill me-1"></i> Eliminar Sala
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Botones de Acción (Unirse / Salir) -->
            <div class="mb-4">
                <?php if ($usuario_id): ?>
                    <?php $sala_abierta = in_array($sala['estado'], ['esperando', 'llena'], true); ?>
                    <?php if ($ya_unido): ?>
                        <div class="card-marino-panel border-success d-flex flex-wrap align-items-center justify-content-between gap-3">
                            <div>
                                <div class="text-success fw-bold">✅ Estás registrado como: <?= $posicion_usuario ?></div>
                                <small class="text-muted"><?= sala_es_gratis($sala) ? 'Sala amistosa: entrada gratis' : 'Apuesta abonada: S/ ' . number_format($sala['monto_apuesta'], 2) ?></small>
                            </div>
                            <?php if ($sala_abierta): ?>
                                <form action="salir_sala.php" method="POST" class="m-0" onsubmit="return confirm('<?= ($sala['creador_id_real'] == $usuario_id) ? '¿Salir de la sala? Se te reembolsará la apuesta y la organización pasará a otro jugador.' : '¿Salir de la sala? Se te reembolsará la apuesta.' ?>');">
                                    <?= csrf_campo() ?>
                                    <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                                    <button type="submit" class="btn btn-danger fw-bold px-4 py-2 shadow">
                                        🚪 Salir de la Sala (Reembolsar)
                                    </button>
                                </form>
                            <?php elseif (!$sala_abierta): ?>
                                <span class="text-muted small"><?= $en_draft ? 'No se puede salir durante el draft.' : 'La sala ya no admite salidas (estado: ' . htmlspecialchars(ucfirst($sala['estado'])) . ').' ?></span>
                            <?php endif; ?>
                        </div>
                    <?php elseif ($sala_abierta): ?>
                        <form action="unirse_equipo.php" method="POST">
                            <?= csrf_campo() ?>
                            <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                            <button type="submit" class="btn btn-success fw-bold btn-lg w-100 py-3 shadow" style="background: linear-gradient(135deg, #00f2fe, #00ffcc); color: #000; border: none;">
                                🎮 Unirme a la Sala (<?= sala_es_gratis($sala) ? 'Entrada gratis' : 'Pagar S/ ' . number_format($sala['monto_apuesta'], 2) ?>)
                            </button>
                            <?php if (!sala_es_gratis($sala) && !empty($saldo_bono_usuario)): ?>
                                <small class="d-block text-center mt-2" style="color:#c4b5fd;">
                                    🎁 Se usa primero tu saldo bono (S/ <?= number_format((float) $saldo_bono_usuario, 2) ?>) y lo que falte sale de tu saldo.
                                    Si ganas, el premio llega como saldo normal.
                                </small>
                            <?php endif; ?>
                        </form>
                    <?php else: ?>
                        <div class="alert alert-secondary bg-dark text-white border-secondary text-center py-3">
                            Esta sala ya no admite jugadores (estado: <?= htmlspecialchars(ucfirst($sala['estado'])) ?>).
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="alert alert-warning bg-dark border-warning text-center py-3">
                        Debes <a href="<?= BASE_URL ?>/auth/login.php" class="text-cyan fw-bold">iniciar sesión</a> para unirte a esta sala.
                    </div>
                <?php endif; ?>
            </div>

        </div>

        <!-- COLUMNA DERECHA -->
        <div class="col-lg-4">
            
            <!-- Lista 1: Jugadores Titulares -->
            <div class="card-marino-panel">
                <h5 class="text-white fw-bold mb-3 d-flex justify-content-between align-items-center">
                    <span>👥 Titulares (5v5)</span>
                    <span class="badge bg-info text-dark"><?= $total_titulares ?>/<?= $max_slots ?></span>
                </h5>

                <div class="d-flex flex-column gap-2">
                    <?php 
                    for ($i = 0; $i < $max_slots; $i++): 
                        if (isset($titulares[$i])):
                            $jugador = $titulares[$i];
                    ?>
                        <div class="slot-jugador-activo mb-0">
                            <div class="d-flex align-items-center gap-2 overflow-hidden">
                                <img src="<?= htmlspecialchars($jugador['avatar'] ?: '../assets/images/default_avatar.jpg') ?>" class="avatar-jugador">
                                <div class="overflow-hidden">
                                    <div class="text-white fw-bold text-truncate d-flex align-items-center gap-2">
                                        <?= htmlspecialchars($jugador['nickname']) ?>
                                        <?php if (in_array($sala['estado'], ['esperando', 'llena'], true)): ?>
                                            <span title="<?= !empty($jugador['listo']) ? 'Listo' : 'Sin confirmar' ?>"><?= !empty($jugador['listo']) ? '✅' : '⏳' ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($jugador['es_capitan'])): ?>
                                            <span class="badge bg-warning text-dark" style="font-size: 0.6rem;">👑 CAPITÁN</span>
                                        <?php endif; ?>
                                    </div>
                                    <small class="texto-secundario">Titular #<?= $i + 1 ?></small>
                                </div>
                            </div>

                            <?php if ($puede_editar_lista): ?>
                                <div class="dropdown">
                                    <button class="btn-action-dots" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="bi bi-three-dots-vertical"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end">
                                        <?php if (empty($jugador['es_capitan'])): ?>
                                            <li>
                                                <form action="cambiar_capitan.php" method="POST" class="m-0">
                                                    <?= csrf_campo() ?>
                                                    <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                                                    <input type="hidden" name="usuario_id" value="<?= $jugador['id'] ?>">
                                                    <input type="hidden" name="accion" value="designar">
                                                    <button type="submit" class="dropdown-item text-warning d-flex align-items-center gap-2">
                                                        <i class="bi bi-award-fill"></i> Designar Capitán
                                                    </button>
                                                </form>
                                            </li>
                                        <?php else: ?>
                                            <li>
                                                <form action="cambiar_capitan.php" method="POST" class="m-0">
                                                    <?= csrf_campo() ?>
                                                    <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                                                    <input type="hidden" name="usuario_id" value="<?= $jugador['id'] ?>">
                                                    <input type="hidden" name="accion" value="quitar">
                                                    <button type="submit" class="dropdown-item text-secondary d-flex align-items-center gap-2">
                                                        <i class="bi bi-award"></i> Quitar Capitán
                                                    </button>
                                                </form>
                                            </li>
                                        <?php endif; ?>
                                        <li><hr class="dropdown-divider border-secondary"></li>
                                        <li>
                                            <form action="promover_jugador.php" method="POST" class="m-0">
                                                <?= csrf_campo() ?>
                                                <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                                                <input type="hidden" name="usuario_id" value="<?= $jugador['id'] ?>">
                                                <input type="hidden" name="accion" value="mover_espera">
                                                <button type="submit" class="dropdown-item text-warning d-flex align-items-center gap-2">
                                                    <i class="bi bi-arrow-down-circle"></i> Mover a Reserva
                                                </button>
                                            </form>
                                        </li>
                                        <li><hr class="dropdown-divider border-secondary"></li>
                                        <li>
                                            <form action="expulsar_jugador.php" method="POST" class="m-0">
                                                <?= csrf_campo() ?>
                                                <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                                                <input type="hidden" name="usuario_id" value="<?= $jugador['id'] ?>">
                                                <button type="submit" class="dropdown-item text-danger d-flex align-items-center gap-2">
                                                    <i class="bi bi-person-x-fill"></i> Expulsar
                                                </button>
                                            </form>
                                        </li>
                                    </ul>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="slot-vacio mb-0 d-flex align-items-center gap-2">
                            <i class="bi bi-dash-circle"></i> <span>Slot Libre</span>
                        </div>
                    <?php 
                        endif;
                    endfor; 
                    ?>
                </div>
            </div>

            <!-- Lista 2: Lista de Espera / Reserva -->
            <div class="card-marino-panel">
                <h6 class="text-warning fw-bold mb-3 d-flex justify-content-between align-items-center">
                    <span>⏳ Lista de Espera (Reserva)</span>
                    <span class="badge bg-warning text-dark"><?= $total_espera ?></span>
                </h6>

                <?php if ($total_espera > 0): ?>
                    <div class="d-flex flex-column gap-2">
                        <?php foreach ($lista_espera as $idx => $esp): ?>
                            <div class="slot-espera-activo mb-0">
                                <div class="d-flex align-items-center gap-2 overflow-hidden">
                                    <img src="<?= htmlspecialchars($esp['avatar'] ?: '../assets/images/default_avatar.jpg') ?>" class="avatar-jugador" style="border-color: #ffc107;">
                                    <div class="overflow-hidden">
                                        <div class="text-white fw-bold text-truncate"><?= htmlspecialchars($esp['nickname']) ?></div>
                                        <small class="text-warning">Reserva #<?= $idx + 1 ?></small>
                                    </div>
                                </div>

                                <?php if ($puede_editar_lista): ?>
                                    <div class="dropdown">
                                        <button class="btn-action-dots" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                            <i class="bi bi-three-dots-vertical"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end">
                                            <li>
                                                <form action="promover_jugador.php" method="POST" class="m-0">
                                                    <?= csrf_campo() ?>
                                                    <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                                                    <input type="hidden" name="usuario_id" value="<?= $esp['id'] ?>">
                                                    <input type="hidden" name="accion" value="subir_titular">
                                                    <button type="submit" class="dropdown-item text-cyan d-flex align-items-center gap-2">
                                                        <i class="bi bi-arrow-up-circle"></i> Subir a Titular
                                                    </button>
                                                </form>
                                            </li>
                                            <li><hr class="dropdown-divider border-secondary"></li>
                                            <li>
                                                <form action="expulsar_jugador.php" method="POST" class="m-0">
                                                    <?= csrf_campo() ?>
                                                    <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                                                    <input type="hidden" name="usuario_id" value="<?= $esp['id'] ?>">
                                                    <button type="submit" class="dropdown-item text-danger d-flex align-items-center gap-2">
                                                        <i class="bi bi-person-x-fill"></i> Expulsar
                                                    </button>
                                                </form>
                                            </li>
                                        </ul>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="text-muted text-center py-2" style="font-size: 0.85rem;">
                        No hay suplentes en espera por ahora.
                    </div>
                <?php endif; ?>
            </div>

            <!-- Detalles de la Sala -->
            <div class="card-marino-panel">
                <h5 class="text-white fw-bold mb-3 border-bottom border-secondary pb-2">📋 Detalles</h5>
                
                <ul class="list-unstyled d-flex flex-column gap-2 mb-0" style="font-size: 0.9rem;">
                    <li class="d-flex justify-content-between">
                        <span class="texto-secundario">Sala nro:</span>
                        <span class="text-white fw-bold">#<?= $sala['id'] ?></span>
                    </li>
                    <li class="d-flex justify-content-between">
                        <span class="texto-secundario">Estado:</span>
                        <span class="text-success fw-bold"><?= ucfirst($sala['estado']) ?></span>
                    </li>
                    <?php $tipo_v = tipo_sala($sala); $info_v = tipos_sala()[$tipo_v]; ?>
                    <li class="d-flex justify-content-between">
                        <span class="texto-secundario">Tipo:</span>
                        <span class="text-white fw-bold"><?= $info_v['icono'] ?> <?= h($info_v['nombre']) ?></span>
                    </li>
                    <?php if (sala_es_gratis($sala)): ?>
                    <li class="d-flex justify-content-between">
                        <span class="texto-secundario">Cuota Entrada:</span>
                        <span class="text-success fw-bold">Gratis</span>
                    </li>
                    <li class="d-flex justify-content-between">
                        <span class="texto-secundario">Premios:</span>
                        <span class="text-muted fw-bold">No hay</span>
                    </li>
                    <?php else: ?>
                    <li class="d-flex justify-content-between">
                        <span class="texto-secundario">Cuota Entrada:</span>
                        <span class="text-white fw-bold">S/ <?= number_format($sala['monto_apuesta'], 2) ?></span>
                    </li>
                    <li class="d-flex justify-content-between">
                        <span class="texto-secundario">Pozo Total (<?= $max_slots ?>p):</span>
                        <span class="text-gold fw-bold">S/ <?= number_format($sala['monto_apuesta'] * $max_slots, 2) ?></span>
                    </li>
                    <?php if ($tipo_v === 'bono'): ?>
                    <li class="d-flex justify-content-between">
                        <span class="texto-secundario">🎁 Bono de la casa:</span>
                        <span class="text-warning fw-bold">+ S/ <?= number_format(bono_sala($sala), 2) ?></span>
                    </li>
                    <?php endif; ?>
                    <li class="d-flex justify-content-between">
                        <span class="texto-secundario">Premio por ganador:</span>
                        <span class="text-gold fw-bold">S/ <?= number_format(premio_estimado_sala($sala), 2) ?></span>
                    </li>
                    <?php endif; ?>
                </ul>
            </div>

        </div>

    </div>

</div>

<?php if ($veto_activo): ?>
<script>
// Cuenta regresiva del turno de ban (el servidor decide: si llega a 0 banea al azar)
(function () {
    const reloj = document.getElementById('cs-reloj'), barra = document.getElementById('cs-barra');
    if (!reloj) return;
    const total = parseInt(reloj.dataset.total, 10) || 30;
    const fin = performance.now() + (parseInt(reloj.dataset.seg, 10) || 0) * 1000;
    let avisado = false;
    function pintar() {
        const resta = Math.max(0, fin - performance.now());
        const seg = Math.ceil(resta / 1000);
        reloj.textContent = seg;
        reloj.classList.toggle('urge', seg <= 10);
        if (barra) barra.style.transform = 'scaleX(' + Math.min(1, resta / (total * 1000)) + ')';
        if (resta <= 0 && !avisado) {
            avisado = true;
            fetch('<?= BASE_URL ?>/salas/estado.php?id=<?= (int) $sala['id'] ?>', { cache: 'no-store' }).catch(function () {});
        }
    }
    pintar();
    setInterval(pintar, 250);
})();
</script>
<?php endif; ?>

<script>
// Se recarga sola cuando alguien confirma "listo", se une, elige en el draft, etc.
(function () {
    const salaId = <?= (int) $sala['id'] ?>;
    let firma = <?= json_encode(sala_firma($pdo, (int) $sala['id'])) ?>;
    setInterval(async function () {
        if (document.querySelector('.dropdown-menu.show')) return;   // no cerrar un menú abierto
        try {
            const r = await fetch('<?= BASE_URL ?>/salas/estado.php?id=' + salaId, { cache: 'no-store' });
            const j = await r.json();
            if (j.firma && j.firma !== firma) {
                location.href = '<?= BASE_URL ?>/salas/ver.php?id=' + salaId;
            }
        } catch (e) { /* sin conexión: reintenta */ }
    }, 3000);
})();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>