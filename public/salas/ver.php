<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

$sala_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Redirigir ANTES de enviar cualquier HTML (el header ya imprime la página)
if ($sala_id <= 0) {
    redirigir('/index.php');
}

require_once __DIR__ . '/../../includes/header.php';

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
    echo "<div class='container my-5 text-center text-white'><h3>Sala no encontrada.</h3><a href='/index.php' class='btn btn-primary mt-3'>Volver al Inicio</a></div>";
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

$max_slots = 10; // 5v5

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
?>

<style>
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
</style>

<div class="container my-4">

    <?php if (isset($_GET['msg'])): ?>
        <div class="alert alert-info bg-dark text-white border-secondary mb-4" role="alert">
            <?= htmlspecialchars($_GET['msg']) ?>
        </div>
    <?php endif; ?>

    <div class="row">
        
        <!-- COLUMNA IZQUIERDA -->
        <div class="col-lg-8">
            
            <!-- Paneles Radiant y Dire -->
            <div class="row mb-3">
                <div class="col-md-6 mb-3 mb-md-0">
                    <div class="card-marino-panel border-success h-100">
                        <h5 class="text-success fw-bold d-flex justify-content-between mb-3">
                            <span>🟢 Radiant</span>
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
                                                <small class="texto-secundario">Radiant #<?= $i + 1 ?> · MMR <?= number_format(mmr_jugador($j)) ?></small>
                                            </div>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="slot-vacio mb-2"><i class="bi bi-dash-circle"></i> Slot disponible</div>
                                <?php endif; ?>
                            <?php endfor; ?>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="card-marino-panel border-danger h-100">
                        <h5 class="text-danger fw-bold d-flex justify-content-between mb-3">
                            <span>🔴 Dire</span>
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
                                                <small class="texto-secundario">Dire #<?= $i + 1 ?> · MMR <?= number_format(mmr_jugador($j)) ?></small>
                                            </div>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="slot-vacio mb-2"><i class="bi bi-dash-circle"></i> Slot disponible</div>
                                <?php endif; ?>
                            <?php endfor; ?>
                        </div>
                    </div>
                </div>
            </div>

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
                    Cuando los 10 titulares estén listos y haya 2 capitanes, el organizador abre el draft de equipos.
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
                        (<?= $draft_turno === 'radiant' ? '🟢 Radiant' : '🔴 Dire' ?>) — elige a un jugador.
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
                        <span class="text-success fw-bold">Radiant MMR <?= number_format($mmr_radiant) ?></span> vs
                        <span class="text-danger fw-bold">Dire MMR <?= number_format($mmr_dire) ?></span>.
                        El organizador ya puede iniciar la partida.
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
                                <?php if (empty($draft_turno)): ?>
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
                                <small class="text-muted">Apuesta abonada: S/ <?= number_format($sala['monto_apuesta'], 2) ?></small>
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
                                🎮 Unirme a la Sala (Pagar S/ <?= number_format($sala['monto_apuesta'], 2) ?>)
                            </button>
                        </form>
                    <?php else: ?>
                        <div class="alert alert-secondary bg-dark text-white border-secondary text-center py-3">
                            Esta sala ya no admite jugadores (estado: <?= htmlspecialchars(ucfirst($sala['estado'])) ?>).
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="alert alert-warning bg-dark border-warning text-center py-3">
                        Debes <a href="/auth/login.php" class="text-cyan fw-bold">iniciar sesión</a> para unirte a esta sala.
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
                    <li class="d-flex justify-content-between">
                        <span class="texto-secundario">Cuota Entrada:</span>
                        <span class="text-white fw-bold">S/ <?= number_format($sala['monto_apuesta'], 2) ?></span>
                    </li>
                    <li class="d-flex justify-content-between">
                        <span class="texto-secundario">Pozo Total (10p):</span>
                        <span class="text-gold fw-bold">S/ <?= number_format($sala['monto_apuesta'] * 10, 2) ?></span>
                    </li>
                </ul>
            </div>

        </div>

    </div>

</div>

<script>
// Se recarga sola cuando alguien confirma "listo", se une, elige en el draft, etc.
(function () {
    const salaId = <?= (int) $sala['id'] ?>;
    let firma = <?= json_encode(sala_firma($pdo, (int) $sala['id'])) ?>;
    setInterval(async function () {
        if (document.querySelector('.dropdown-menu.show')) return;   // no cerrar un menú abierto
        try {
            const r = await fetch('/salas/estado.php?id=' + salaId, { cache: 'no-store' });
            const j = await r.json();
            if (j.firma && j.firma !== firma) {
                location.href = '/salas/ver.php?id=' + salaId;
            }
        } catch (e) { /* sin conexión: reintenta */ }
    }, 3000);
})();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>