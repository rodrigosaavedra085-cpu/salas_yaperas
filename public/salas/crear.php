<?php
// public/salas/crear.php
// Solo usuarios con rol 'mod' o 'admin' pueden crear salas.
// Al crear la sala actúan como moderadores: sin cobro de apuesta ni cupo de jugador.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

requiere_login();

$usuario_id = (int) $_SESSION['usuario_id'];

$stmt_usuario = $pdo->prepare('SELECT saldo, rol FROM usuarios WHERE id = ?');
$stmt_usuario->execute([$usuario_id]);
$datos_usuario = $stmt_usuario->fetch(PDO::FETCH_ASSOC) ?: ['saldo' => 0, 'rol' => 'cliente'];

$saldo_actual     = (float) ($datos_usuario['saldo'] ?? 0);
$rol_usuario      = (string) ($datos_usuario['rol'] ?? $_SESSION['rol'] ?? 'cliente');
$puede_crear_sala = in_array($rol_usuario, ['mod', 'admin'], true);

if (!$puede_crear_sala) {
    redirigir_msg('/index.php', 'Solo los moderadores y administradores pueden crear salas.');
}

const APUESTA_MINIMA = 2.00;    // con comisión / con bono: tiene que cubrir la comisión de S/ 1 y dejar premio
const APUESTA_MINIMA_SIN_COMISION = 1.00;
const APUESTA_MAXIMA = 500.00;
const BONO_MINIMO    = 1.00;
const BONO_MAXIMO    = 500.00;

asegurar_tipos_sala($pdo);   // agrega las columnas tipo/bono la primera vez
$es_admin_usuario = ($rol_usuario === 'admin');
$tipos            = tipos_sala();
$servidores_validos  = ['Perú', 'Chile', 'Brasil'];

// Juegos (ver juegos_config() en includes/helpers.php)
$juegos         = juegos_config();
$juegos_validos = $logos = $descripciones = $formatos = $habilitados = [];
foreach ($juegos as $clave => $j) {
    $juegos_validos[$clave] = $j['nombre'];
    $logos[$clave]          = juego_logo_url($clave);
    $descripciones[$clave]  = $j['descripcion'];
    $formatos[$clave]       = ['nombre' => $j['formato'], 'jugadores' => $j['jugadores']];
    $habilitados[$clave]    = $j['habilitado'];
}

// null = todavía no eligió juego (o eligió uno no disponible)
$juego_pedido = $_POST['juego'] ?? $_GET['juego'] ?? '';
$juego_sel    = (isset($habilitados[$juego_pedido]) && $habilitados[$juego_pedido]) ? $juego_pedido : null;

$mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $juego_sel !== null) {
    if (!csrf_valido()) {
        $mensaje = 'La sesión del formulario expiró. Vuelve a intentarlo.';
    } else {
        $titulo   = preg_replace('/\s+/u', ' ', trim($_POST['titulo'] ?? ''));
        $monto    = $_POST['monto_apuesta'] ?? '';
        $servidor = $_POST['servidor'] ?? 'Perú';
        $tipo     = (string) ($_POST['tipo'] ?? 'normal');
        $bono_in  = $_POST['bono'] ?? '';
        if (!in_array($servidor, $servidores_validos, true)) {
            $servidor = 'Perú';
        }

        $monto_val = 0.0;
        $bono_val  = 0.0;
        $error     = '';

        if (!isset($tipos[$tipo])) {
            $error = 'Elige un tipo de sala válido.';
        } elseif ($tipo === 'bono' && !$es_admin_usuario) {
            $error = 'Solo un administrador puede crear salas con bono de la casa.';
        } elseif ($titulo === '' || mb_strlen($titulo) > 60) {
            $error = 'Escribe un nombre de sala de hasta 60 caracteres.';
        } elseif ($tipo !== 'amistoso') {
            $minimo = ($tipo === 'sin_comision') ? APUESTA_MINIMA_SIN_COMISION : APUESTA_MINIMA;
            if (!is_numeric($monto)) {
                $error = 'Ingresa un monto de apuesta válido.';
            } else {
                $monto_val = round((float) $monto, 2);
                if ($monto_val < $minimo || $monto_val > APUESTA_MAXIMA) {
                    $error = 'La apuesta debe estar entre S/ ' . number_format($minimo, 2)
                           . ' y S/ ' . number_format(APUESTA_MAXIMA, 2) . '.';
                }
            }
            if ($error === '' && $tipo === 'bono') {
                if (!is_numeric($bono_in)) {
                    $error = 'Ingresa el monto del bono.';
                } else {
                    $bono_val = round((float) $bono_in, 2);
                    if ($bono_val < BONO_MINIMO || $bono_val > BONO_MAXIMO) {
                        $error = 'El bono debe estar entre S/ ' . number_format(BONO_MINIMO, 2)
                               . ' y S/ ' . number_format(BONO_MAXIMO, 2) . '.';
                    }
                }
            }
        }

        if ($error !== '') {
            $mensaje = $error;
        } else {
            try {
                $pdo->beginTransaction();

                // La comisión ya no es un porcentaje: depende del tipo (ver comision_sala() en helpers.php).
                // Amistoso: monto_apuesta = 0, así unirse/salir/expulsar no mueven dinero.
                $pdo->prepare("
                    INSERT INTO salas (titulo, juego, tipo, monto_apuesta, bono, comision_porcentaje, estado, creador_id, servidor)
                    VALUES (?, ?, ?, ?, ?, 0.00, 'esperando', ?, ?)
                ")->execute([$titulo, $juego_sel, $tipo, $monto_val, $bono_val, $usuario_id, $servidor]);
                $nueva_sala_id = (int) $pdo->lastInsertId();

                // El creador mod/admin actúa como moderador: no se le cobra apuesta ni entra como jugador titular.
                $pdo->commit();
                redirigir_msg('/salas/ver.php?id=' . $nueva_sala_id,
                    'Sala creada (' . $tipos[$tipo]['nombre'] . ') en modo moderador.');

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('crear sala: ' . $e->getMessage());
                $mensaje = 'No se pudo crear la sala. Inténtalo de nuevo.';
            }
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
    .card-marino-panel {
        background: linear-gradient(145deg, #0b1726, #07121f);
        border: 1px solid #1e3a5f;
        border-radius: 12px;
        padding: 25px;
        margin-bottom: 20px;
    }
    .form-control, .form-select {
        background-color: #060d16 !important;
        border: 1px solid #1e3a5f !important;
        color: #ffffff !important;
        border-radius: 8px;
        padding: 10px 15px;
    }
    .form-control:focus, .form-select:focus {
        border-color: #00ffcc !important;
        box-shadow: 0 0 10px rgba(0, 255, 204, 0.2);
    }
    .form-label {
        font-weight: 600;
        color: #94a3b8;
        font-size: 0.9rem;
        margin-bottom: 6px;
    }
    .text-cyan { color: #00ffcc !important; }
    .text-gold { color: #ffc107 !important; }
    
    .format-card {
        background-color: #060d16;
        border: 1px solid #1e3a5f;
        border-radius: 8px;
        padding: 12px;
        transition: all 0.2s ease;
    }
    .format-card.selected {
        border-color: #00ffcc;
        background: rgba(0, 255, 204, 0.05);
        box-shadow: 0 0 15px rgba(0, 255, 204, 0.15);
    }
    .game-pick {
        display: block;
        text-decoration: none;
        text-align: center;
        background: linear-gradient(145deg, #0b1726, #07121f);
        border: 1px solid #1e3a5f;
        border-radius: 12px;
        padding: 40px 20px;
        transition: all 0.2s ease;
    }
    .game-pick:hover {
        border-color: #00ffcc;
        box-shadow: 0 0 20px rgba(0, 255, 204, 0.2);
        transform: translateY(-3px);
    }
    .game-pick .logo-box {
        height: 120px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 16px;
    }
    .game-pick .logo-box img {
        max-width: 100%;
        max-height: 100%;
        object-fit: contain;
        transition: transform 0.2s ease;
    }
    .game-pick:hover .logo-box img { transform: scale(1.06); }
    .tipo-card {
        display: block; width: 100%; height: 100%;
        text-align: left; cursor: pointer;
        background: #060d16; border: 1px solid #1e3a5f; border-radius: 10px;
        padding: 14px; color: #fff; transition: all .15s ease;
    }
    .tipo-card:hover { border-color: #00ffcc; transform: translateY(-2px); }
    .tipo-card.selected { border-color: #00ffcc; background: rgba(0,255,204,.07); box-shadow: 0 0 15px rgba(0,255,204,.15); }
    .tipo-card.bloqueado { opacity: .4; cursor: not-allowed; transform: none; border-color: #1e3a5f; }
    .tipo-card .t-icono { font-size: 1.5rem; line-height: 1; }
    .tipo-card .t-nombre { font-weight: 700; margin-top: 6px; }
    .tipo-card .t-desc { color: #94a3b8; font-size: .78rem; margin-top: 2px; line-height: 1.3; }
    .resumen-sala { background: #060d16; border: 1px dashed #1e3a5f; border-radius: 10px; padding: 12px 14px; font-size: .88rem; }
    .resumen-sala .fila { display: flex; justify-content: space-between; padding: 3px 0; color: #94a3b8; }
    .resumen-sala .fila b { color: #fff; }
    .resumen-sala .total { border-top: 1px solid #1e3a5f; margin-top: 6px; padding-top: 8px; color: #fff; font-weight: 700; }
    .logo-titulo {
        height: 38px;
        width: auto;
        max-width: 90px;
        object-fit: contain;
        vertical-align: middle;
        margin-right: 8px;
    }
</style>

<?php if ($juego_sel === null): ?>
<!-- PASO 1: elegir el juego -->
<div class="container my-4" style="max-width: 1000px;">
    <div class="mb-4">
        <h2 class="text-white fw-bold mb-1">🎮 Crear Nueva Sala</h2>
        <p class="text-muted mb-0" style="font-size: 0.9rem;">Primero elige el juego de tu sala (Modo Moderador · <?= h(strtoupper($rol_usuario)) ?>).</p>
    </div>

    <div class="row g-3">
        <?php foreach ($juegos_validos as $clave => $nombre): ?>
            <div class="col-md-4">
                <?php if ($habilitados[$clave]): ?>
                    <a href="crear.php?juego=<?= urlencode($clave) ?>" class="game-pick">
                <?php else: ?>
                    <div class="game-pick" style="opacity:.45; cursor:not-allowed;" title="Próximamente">
                <?php endif; ?>
                    <div class="logo-box">
                        <img src="<?= h($logos[$clave]) ?>" alt="<?= h($nombre) ?>">
                    </div>
                    <div class="text-white fw-bold fs-4"><?= h($nombre) ?></div>
                    <div class="text-muted mt-1" style="font-size: 0.85rem;">
                        <?= $habilitados[$clave] ? h($descripciones[$clave]) : 'Próximamente' ?>
                    </div>
                <?php if ($habilitados[$clave]): ?>
                    </a>
                <?php else: ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php
    require_once __DIR__ . '/../../includes/footer.php';
    exit;
endif;
?>

<!-- PASO 2: crear la sala del juego elegido -->
<div class="container my-4" style="max-width: 1000px;">
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="text-white fw-bold mb-1"><img src="<?= h($logos[$juego_sel]) ?>" alt="" class="logo-titulo">Crear Sala de <?= h($juegos_validos[$juego_sel]) ?></h2>
            <p class="text-muted mb-0" style="font-size: 0.9rem;">Configura tu lobby competitivo para la comunidad en <?= h($juegos_validos[$juego_sel]) ?>. <a href="crear.php" class="text-cyan text-decoration-none">← Cambiar juego</a></p>
        </div>
        <div class="card-marino-panel py-2 px-3 mb-0">
            <span class="text-gold" style="font-size: 0.8rem;">🛡️ Rol <?= h(strtoupper($rol_usuario)) ?> · Moderador</span>
            <div class="text-cyan fw-bold fs-6">Sin cobro de apuesta</div>
        </div>
    </div>

    <div class="alert alert-info bg-dark border-info text-info mb-4">
        Como <strong><?= h(strtoupper($rol_usuario)) ?></strong>, crearás esta sala en modo moderador: no se te descontará saldo ni ocuparás cupo como jugador apostador.
    </div>

    <?php if ($mensaje): ?>
        <div class="alert alert-danger bg-dark border-danger text-danger mb-4"><?= h($mensaje) ?></div>
    <?php endif; ?>

    <form method="POST">
        <?= csrf_campo() ?>
        <input type="hidden" name="juego" value="<?= h($juego_sel) ?>">
        <?php $tipo_sel = isset($tipos[$_POST['tipo'] ?? '']) ? $_POST['tipo'] : 'normal'; ?>
        <input type="hidden" name="tipo" id="tipo" value="<?= h($tipo_sel) ?>">

        <div class="card-marino-panel">
            <h5 class="text-white fw-bold mb-3 pb-2 border-bottom border-secondary border-opacity-25">🎲 Tipo de sala</h5>
            <div class="row g-3">
                <?php foreach ($tipos as $clave => $t):
                    $bloqueado = ($clave === 'bono' && !$es_admin_usuario); ?>
                    <div class="col-6 col-lg-3">
                        <button type="button"
                                class="tipo-card<?= $clave === $tipo_sel ? ' selected' : '' ?><?= $bloqueado ? ' bloqueado' : '' ?>"
                                data-tipo="<?= h($clave) ?>" <?= $bloqueado ? 'disabled title="Solo administradores"' : '' ?>>
                            <div class="t-icono"><?= $t['icono'] ?></div>
                            <div class="t-nombre"><?= h($t['nombre']) ?></div>
                            <div class="t-desc"><?= h($t['desc']) ?><?= $bloqueado ? ' (solo admin)' : '' ?></div>
                        </button>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="row">
            
            <!-- Columna Izquierda -->
            <div class="col-lg-6">
                <div class="card-marino-panel h-100">
                    <h5 class="text-white fw-bold mb-3 pb-2 border-bottom border-secondary border-opacity-25">⚙️ Configuración General</h5>

                    <div class="mb-3">
                        <label class="form-label">Nombre de la Sala</label>
                        <input type="text" name="titulo" class="form-control" placeholder="Ej: Sala Yapera Pro #1" maxlength="60" required value="<?= h($_POST['titulo'] ?? '') ?>">
                    </div>

                    <div class="mb-3" id="grupo_apuesta">
                        <label class="form-label">Apuesta por Jugador (S/)</label>
                        <input type="number" step="0.50" min="<?= APUESTA_MINIMA_SIN_COMISION ?>" max="<?= APUESTA_MAXIMA ?>" name="monto_apuesta" id="monto_apuesta" class="form-control" placeholder="Ej: 6" value="<?= h($_POST['monto_apuesta'] ?? '') ?>">
                        <div class="form-text text-muted mt-1" id="ayuda_apuesta"></div>
                    </div>

                    <div class="mb-3" id="grupo_bono" style="display:none;">
                        <label class="form-label">🎁 Bono de la casa (S/)</label>
                        <input type="number" step="0.50" min="<?= BONO_MINIMO ?>" max="<?= BONO_MAXIMO ?>" name="bono" id="bono" class="form-control" placeholder="Ej: 5" value="<?= h($_POST['bono'] ?? '') ?>">
                        <div class="form-text text-muted mt-1">Se suma al premio y se reparte entre los ganadores. Lo pone la plataforma.</div>
                    </div>

                    <div class="resumen-sala mb-3" id="resumen"></div>

                    <div class="mb-3">
                        <label class="form-label">Contraseña (Opcional)</label>
                        <input type="password" class="form-control" placeholder="Próximamente" disabled>
                    </div>
                </div>
            </div>

            <!-- Columna Derecha -->
            <div class="col-lg-6">
                <div class="card-marino-panel h-100">
                    <h5 class="text-white fw-bold mb-3 pb-2 border-bottom border-secondary border-opacity-25">🎯 Formato y Servidor</h5>

                    <div class="mb-3">
                        <label class="form-label">Formato de Juego</label>
                        <div class="row g-2">
                            <div class="col-6">
                                <div class="format-card selected text-center">
                                    <div class="text-white fw-bold">🛡️ <?= h($formatos[$juego_sel]['nombre']) ?></div>
                                    <small class="text-muted" style="font-size: 0.75rem;"><?= $formatos[$juego_sel]['jugadores'] ?> Jugadores</small>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="format-card text-center opacity-50">
                                    <div class="text-white fw-bold">⚔️ 1 vs 1</div>
                                    <small class="text-muted" style="font-size: 0.75rem;">Próximamente</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Ubicación del Servidor</label>
                        <select class="form-select" name="servidor">
                            <option value="Perú">🇵🇪 Perú (Recomendado)</option>
                            <option value="Chile">🇨🇱 Chile</option>
                            <option value="Brasil">🇧🇷 Brasil</option>
                        </select>
                    </div>

                    <div class="mt-4 pt-3">
                        <button type="submit" class="btn btn-success fw-bold w-100 py-3 shadow" style="font-size: 1.05rem; background: linear-gradient(135deg, #00f2fe, #00ffcc); color: #000; border: none;">
                            🛡️ Publicar Sala (Moderador)
                        </button>
                    </div>

                </div>
            </div>

        </div>
    </form>
</div>

<script>
    const JUGADORES = <?= (int) $formatos[$juego_sel]['jugadores'] ?>;
    const GANADORES = JUGADORES / 2;
    const COMISION  = <?= json_encode(comision_por_jugador()) ?>;
    const MIN       = { normal: <?= APUESTA_MINIMA ?>, bono: <?= APUESTA_MINIMA ?>, sin_comision: <?= APUESTA_MINIMA_SIN_COMISION ?> };
    const inputTipo    = document.getElementById('tipo');
    const inputApuesta = document.getElementById('monto_apuesta');
    const inputBono    = document.getElementById('bono');
    const grupoApuesta = document.getElementById('grupo_apuesta');
    const grupoBono    = document.getElementById('grupo_bono');
    const ayuda        = document.getElementById('ayuda_apuesta');
    const resumen      = document.getElementById('resumen');
    const s2 = (n) => 'S/ ' + n.toFixed(2);

    function fila(txt, val, cls) { return '<div class="fila ' + (cls || '') + '"><span>' + txt + '</span><b>' + val + '</b></div>'; }

    function calcular() {
        const tipo = inputTipo.value;
        const esAmistoso = tipo === 'amistoso';
        grupoApuesta.style.display = esAmistoso ? 'none' : '';
        grupoBono.style.display    = tipo === 'bono' ? '' : 'none';
        inputApuesta.required = !esAmistoso;
        inputBono.required    = tipo === 'bono';
        inputApuesta.disabled = esAmistoso;
        inputBono.disabled    = tipo !== 'bono';
        if (!esAmistoso) inputApuesta.min = MIN[tipo];

        if (esAmistoso) {
            resumen.innerHTML = fila('Entrada', 'Gratis') + fila('Premios', 'No hay') +
                '<div class="fila total"><span>Partida por diversión 🤝</span><b></b></div>';
            return;
        }

        const apuesta  = parseFloat(inputApuesta.value) || 0;
        const bono     = tipo === 'bono' ? (parseFloat(inputBono.value) || 0) : 0;
        const comision = (tipo === 'normal' || tipo === 'bono') ? COMISION : 0;
        const pozo     = apuesta * JUGADORES;
        const neto     = pozo - comision * JUGADORES + bono;
        const premio   = Math.max(0, Math.floor(neto / GANADORES * 100) / 100);

        ayuda.textContent = tipo === 'sin_comision'
            ? 'Sin comisión: todo lo apostado va para los ganadores.'
            : 'Comisión de la plataforma: ' + s2(COMISION) + ' por jugador.';

        resumen.innerHTML =
            fila('Pozo (' + JUGADORES + ' jugadores)', s2(pozo)) +
            fila('Comisión', comision ? '− ' + s2(comision * JUGADORES) : 'No se cobra') +
            (tipo === 'bono' ? fila('Bono de la casa', '+ ' + s2(bono)) : '') +
            '<div class="fila total"><span>Premio por ganador (' + GANADORES + ')</span><b class="text-gold">' + s2(premio) + '</b></div>';
    }

    document.querySelectorAll('.tipo-card').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (btn.disabled) return;
            document.querySelectorAll('.tipo-card').forEach((b) => b.classList.remove('selected'));
            btn.classList.add('selected');
            inputTipo.value = btn.dataset.tipo;
            calcular();
        });
    });
    inputApuesta.addEventListener('input', calcular);
    inputBono.addEventListener('input', calcular);
    calcular();
</script>
