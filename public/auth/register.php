<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

$error = '';
$roles_validos = ['Carry', 'Mid', 'Off', 'Pos 4', 'Pos 5'];
$csgo_rangos_validos = [
    'Silver - Gold Nova',
    'Master Guardian - DMG',
    'Legendary Eagle - Global',
    'Premier / FACEIT',
];
$csgo_roles_validos = [
    'Entry Fragger',
    'AWPer',
    'Rifler / Support',
    'Lurker / IGL',
];

$catalogo_juegos = [];
foreach (juegos_config() as $clave => $j) {
    $catalogo_juegos[$clave] = [
        'nombre'     => $j['nombre'],
        'logo'       => juego_logo_url($clave),
        'habilitado' => !empty($j['habilitado']),
    ];
}
// La clave 'csgo' se mantiene (BD y salas), pero en el registro se presenta como CS2.
$catalogo_juegos['csgo']['nombre'] = 'Counter-Strike 2';
$catalogo_juegos['csgo']['logo']   = (defined('BASE_URL') ? BASE_URL : '') . '/assets/images/juegos/cs2.jpg';
$catalogo_juegos['otros'] = ['nombre' => 'Otros juegos', 'logo' => null, 'habilitado' => true];

// Datos extra para las tarjetas de juego del registro.
$juegos_extra = [
    'dota2' => ['color' => '#e0453a', 'sub' => '5 vs 5 · Captains Mode'],
    'csgo'  => ['color' => '#f0922b', 'sub' => '5 vs 5 · Competitivo', 'foto' => true],
    'l4d2'  => ['color' => '#6fbf4a', 'sub' => '4 vs 4 · Cooperativo / Versus', 'ancho' => true],
    'otros' => ['color' => '#9b7bff', 'sub' => 'Cuéntanos cuáles en tu perfil'],
];

// Paso del asistente donde se muestra el error (juegos | identidad | perfil | acceso).
$paso_error = 'juegos';

$old = [
    'email'           => '',
    'nickname'        => '',
    'juegos'          => [],
    'roles'           => [],
    'mmr_core'        => 0,
    'mmr_support'     => 0,
    'csgo_rango'      => '',
    'csgo_rol'        => '',
    'codigo_referido' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $nickname = preg_replace('/\s+/u', ' ', trim($_POST['nickname'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $juegos_selected = array_values(array_intersect(array_keys($catalogo_juegos), (array) ($_POST['juegos'] ?? [])));

    $juega_dota = in_array('dota2', $juegos_selected, true);
    $roles_selected = $juega_dota
        ? array_values(array_intersect($roles_validos, (array) ($_POST['roles'] ?? [])))
        : [];
    $mmr_core = $juega_dota ? (int) ($_POST['mmr_core'] ?? 0) : 0;
    $mmr_support = $juega_dota ? (int) ($_POST['mmr_support'] ?? 0) : 0;

    $juega_csgo = in_array('csgo', $juegos_selected, true);
    $csgo_rango_raw = trim($_POST['csgo_rango'] ?? '');
    $csgo_rol_raw = trim($_POST['csgo_rol'] ?? '');
    $csgo_rango = ($juega_csgo && in_array($csgo_rango_raw, $csgo_rangos_validos, true)) ? $csgo_rango_raw : '';
    $csgo_rol = ($juega_csgo && in_array($csgo_rol_raw, $csgo_roles_validos, true)) ? $csgo_rol_raw : '';

    $codigo_referido = mb_substr(trim($_POST['codigo_referido'] ?? ''), 0, 50);

    $old = [
        'email'           => $email,
        'nickname'        => $nickname,
        'juegos'          => $juegos_selected,
        'roles'           => $roles_selected,
        'mmr_core'        => $mmr_core,
        'mmr_support'     => $mmr_support,
        'csgo_rango'      => $csgo_rango,
        'csgo_rol'        => $csgo_rol,
        'codigo_referido' => $codigo_referido,
    ];

    if (!csrf_valido()) {
        $error = "La sesión del formulario expiró. Inténtalo de nuevo."; $paso_error = 'acceso';
    } elseif (count($juegos_selected) < 1) {
        $error = "Selecciona al menos un juego: ¿cuál te trajo a La Pecera?"; $paso_error = 'juegos';
    } elseif ($juega_dota && (count($roles_selected) < 1 || count($roles_selected) > 3)) {
        $error = "Para Dota 2 debes seleccionar como mínimo 1 y como máximo 3 roles."; $paso_error = 'perfil';
    } elseif ($juega_csgo && ($csgo_rango === '' || $csgo_rol === '')) {
        $error = "Para Counter-Strike 2 selecciona tu rango o nivel y tu rol principal."; $paso_error = 'perfil';
    } elseif ($email === '' || $nickname === '' || $password === '') {
        $error = "Por favor completa todos los campos obligatorios."; $paso_error = 'identidad';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
        $error = "Ingresa un correo electrónico válido."; $paso_error = 'identidad';
    } elseif (mb_strlen($nickname) < 3 || mb_strlen($nickname) > 30) {
        $error = "El nickname debe tener entre 3 y 30 caracteres."; $paso_error = 'identidad';
    } elseif (strlen($password) < 8) {
        $error = "La contraseña debe tener al menos 8 caracteres."; $paso_error = 'acceso';
    } elseif ($password !== $confirm_password) {
        $error = "Las contraseñas no coinciden."; $paso_error = 'acceso';
    } elseif ($mmr_core < 0 || $mmr_core > 15000 || $mmr_support < 0 || $mmr_support > 15000) {
        $error = "El MMR debe estar entre 0 y 15000."; $paso_error = 'perfil';
    } elseif (empty($_POST['terms'])) {
        $error = "Debes confirmar que eres mayor de 18 años y aceptar los términos."; $paso_error = 'acceso';
    } else {
        $roles  = implode(', ', $roles_selected);
        $juegos = implode(',', $juegos_selected);

        $stmt_check = $pdo->prepare("SELECT id FROM usuarios WHERE email = ? OR nickname = ?");
        $stmt_check->execute([$email, $nickname]);
        if ($stmt_check->fetch()) {
            $error = "El correo electrónico o el nickname ya están registrados."; $paso_error = 'identidad';
        } else {
            $password_hash = password_hash($password, PASSWORD_BCRYPT);

            try {
                try {
                    $pdo->prepare("
                        INSERT INTO usuarios (email, nickname, password, rol_principal, juegos, mmr_core, mmr_support, codigo_referido, saldo)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0.00)
                    ")->execute([$email, $nickname, $password_hash, $roles, $juegos, $mmr_core, $mmr_support, $codigo_referido]);
                } catch (PDOException $e) {
                    if ((int) ($e->errorInfo[1] ?? 0) !== 1054) {
                        throw $e;
                    }
                    $pdo->prepare("
                        INSERT INTO usuarios (email, nickname, password, rol_principal, mmr_core, mmr_support, codigo_referido, saldo)
                        VALUES (?, ?, ?, ?, ?, ?, ?, 0.00)
                    ")->execute([$email, $nickname, $password_hash, $roles, $mmr_core, $mmr_support, $codigo_referido]);
                }

                header('Location: login.php?msg=' . urlencode('Cuenta creada con éxito. Inicia sesión.'));
                exit;
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $error = "El correo electrónico o el nickname ya están registrados."; $paso_error = 'identidad';
                } else {
                    error_log('register: ' . $e->getMessage());
                    $error = "Hubo un error al registrar la cuenta. Inténtalo de nuevo."; $paso_error = 'acceso';
                }
            }
        }
    }
}

$juega_dota_ui = in_array('dota2', $old['juegos'], true);
$juega_csgo_ui = in_array('csgo', $old['juegos'], true);
$paso_inicial  = $error !== '' ? $paso_error : 'juegos';
$icono_rol     = ['Carry' => '⚔️', 'Mid' => '⚡', 'Off' => '🛡️', 'Pos 4' => '🔥', 'Pos 5' => '✨'];
$pos_rol       = ['Carry' => 'Pos 1', 'Mid' => 'Pos 2', 'Off' => 'Pos 3', 'Pos 4' => 'Soporte', 'Pos 5' => 'Soporte duro'];
$sub_rango     = [
    'Silver - Gold Nova'       => 'Empezando el camino',
    'Master Guardian - DMG'    => 'Nivel medio',
    'Legendary Eagle - Global' => 'Nivel alto',
    'Premier / FACEIT'         => 'Competitivo serio',
];
$v_reg = @filemtime(__DIR__ . '/../assets/css/registro.css') ?: 1;
$v_js  = @filemtime(__DIR__ . '/../assets/js/registro.js') ?: 1;

require_once __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/registro.css?v=<?= $v_reg ?>">

<div class="reg-shell">
<div class="reg nojs" id="reg" data-start="<?= h($paso_inicial) ?>" data-has-error="<?= $error !== '' ? '1' : '0' ?>">
    <div class="reg-bubbles" id="reg-bubbles" aria-hidden="true"></div>

    <!-- ===== Guía: Tiburoncín + carnet en vivo ===== -->
    <aside class="reg-guide" aria-label="Tu guía">
        <div class="guide-wrap">
            <div class="guide-head">
                <div class="guide-shark" id="guide-shark">
                    <img src="<?= BASE_URL ?>/assets/images/logo-icono.png?v=2" alt="Tiburoncín">
                </div>
                <div>
                    <div class="guide-name">TIBURONCÍN</div>
                    <div class="guide-role">Tu guía en La Pecera</div>
                </div>
            </div>
            <div class="guide-bubble swap" id="guide-bubble" aria-live="polite" style="margin-top:16px">
                <p>¡Eh, nuevo por aquí! Soy <strong>Tiburoncín</strong>. Antes de sumergirnos: ¿qué juego te trajo a La Pecera?</p>
            </div>
        </div>

        <div class="carnet" aria-hidden="true">
            <div class="carnet-tag"><span>CARNET DE LA PECERA</span><b>N.º 0000</b></div>
            <div class="carnet-main">
                <div class="carnet-avatar" id="carnet-avatar">🦈</div>
                <div>
                    <div class="carnet-nick vacio" id="carnet-nick">Sin nombre aún</div>
                    <div class="carnet-sub" id="carnet-sub">Recién llegado</div>
                </div>
            </div>
            <div class="carnet-games" id="carnet-games"></div>
            <div class="carnet-roles" id="carnet-roles"></div>
        </div>
    </aside>

    <!-- ===== Tarjeta del asistente ===== -->
    <section class="reg-card" id="reg-card">
        <h1 class="reg-title">Únete a la <span>tribu de Tiburoncín</span></h1>
        <p class="reg-lead">Cuatro movimientos y estás dentro. Bájale el ritmo a la ansiedad: puedes volver atrás cuando quieras.</p>

        <div class="depth" aria-hidden="true">
            <div class="depth-track">
                <div class="depth-fill" id="depth-fill" style="width:0"></div>
                <div class="depth-diver" id="depth-diver" style="left:0">
                    <img src="<?= BASE_URL ?>/assets/images/logo-icono.png?v=2" alt="">
                </div>
            </div>
            <ul class="depth-marks" id="depth-marks"></ul>
        </div>

        <?php if (!empty($error)): ?>
            <div class="reg-alert" role="alert"><?= h($error) ?></div>
        <?php endif; ?>

        <form action="register.php" method="POST" id="form-registro" novalidate autocomplete="on">
            <?= csrf_campo() ?>

            <!-- Paso 1 · Juegos -->
            <div class="step" data-step="juegos">
                <h2 class="step-q">¿Qué juego te trajo a La Pecera?</h2>
                <p class="step-hint">Elige uno o varios. Podrás cambiarlo después desde tu perfil.</p>
                <div class="game-grid2">
                    <?php foreach ($catalogo_juegos as $clave => $jg):
                        $ex = $juegos_extra[$clave] ?? ['color' => '#00d2ff', 'sub' => ''];
                        $foto = !empty($ex['foto']); ?>
                        <div class="gwrap">
                            <input type="checkbox" class="gcheck" name="juegos[]" value="<?= h($clave) ?>" id="juego_<?= h($clave) ?>"
                                   data-logo="<?= h($jg['logo'] ?? '') ?>"
                                   <?= in_array($clave, $old['juegos'], true) ? 'checked' : '' ?>>
                            <label class="gcard" for="juego_<?= h($clave) ?>" style="--accent: <?= h($ex['color']) ?>">
                                <span class="gcard-art <?= $foto ? 'photo' : '' ?> <?= !empty($ex['ancho']) ? 'wide' : '' ?> <?= $jg['logo'] ? '' : 'emoji' ?>"
                                      <?= $foto ? 'style="background-image:url(' . h($jg['logo']) . ')"' : '' ?>>
                                    <?php if ($jg['logo'] && !$foto): ?>
                                        <img src="<?= h($jg['logo']) ?>" alt="" loading="lazy">
                                    <?php elseif (!$jg['logo']): ?>🎮<?php endif; ?>
                                </span>
                                <span class="gcard-tick">✓</span>
                                <span class="gcard-info">
                                    <span class="gcard-name"><?= h($jg['nombre']) ?></span>
                                    <span class="gcard-sub"><?= h($ex['sub']) ?></span>
                                    <?php if (!$jg['habilitado']): ?><span class="gcard-soon">Salas próximamente</span><?php endif; ?>
                                </span>
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="msg" id="msg-juegos"></div>
            </div>

            <!-- Paso 2 · Identidad -->
            <div class="step" data-step="identidad">
                <h2 class="step-q">¿Cómo te van a conocer?</h2>
                <p class="step-hint">Tu nombre y tu correo. Lo demás viene después.</p>
                <div class="fgrid">
                    <div class="field">
                        <label class="lbl" for="nickname">Nickname</label>
                        <input type="text" id="nickname" name="nickname" class="inp" placeholder="Tu nickname de jugador"
                               value="<?= h($old['nickname']) ?>" minlength="3" maxlength="30" autocomplete="nickname" required>
                        <div class="note">Tu nickname es <b>único</b>: nadie más podrá usarlo y no se puede cambiar después (salvo pagando el cambio de nick). Elígelo bien.</div>
                        <div class="msg" id="msg-nick"></div>
                    </div>
                    <div class="field">
                        <label class="lbl" for="email">Correo electrónico</label>
                        <input type="email" id="email" name="email" class="inp" placeholder="tucorreo@dominio.com"
                               value="<?= h($old['email']) ?>" maxlength="120" autocomplete="email" required>
                        <div class="note">Te enviaremos un <b>código de verificación</b> a este correo: es obligatorio para crear la cuenta. Úsalo también para <b>recuperar tu contraseña</b> si la olvidas.</div>
                        <div class="msg" id="msg-email"></div>
                    </div>
                </div>
            </div>

            <!-- Paso 3 · Perfil de juego (solo Dota 2 / CS2) -->
            <div class="step" data-step="perfil">
                <h2 class="step-q">Cuéntanos cómo juegas</h2>
                <p class="step-hint">Con esto los capitanes y las salas te ubican mejor. Puedes ajustarlo luego.</p>

                <div class="sub-block" id="seccion-dota" <?= $juega_dota_ui ? '' : 'hidden' ?>>
                    <h3 class="sub-title"><img src="<?= h($catalogo_juegos['dota2']['logo']) ?>" alt="">Dota 2 · roles <em>hasta 3</em></h3>
                    <div class="pick-row">
                        <?php foreach ($roles_validos as $i => $rol): $rid = 'role_' . $i; ?>
                            <div class="pick">
                                <input type="checkbox" class="role-checkbox" name="roles[]" value="<?= h($rol) ?>" id="<?= $rid ?>"
                                       <?= in_array($rol, $old['roles'], true) ? 'checked' : '' ?>>
                                <label for="<?= $rid ?>"><?= $icono_rol[$rol] ?> <?= h($rol) ?><small><?= h($pos_rol[$rol]) ?></small></label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="msg" id="msg-roles"></div>

                    <div class="fgrid" style="margin-top:8px">
                        <div class="field">
                            <label class="lbl" for="mmr_core">⚔️ MMR Core <span class="mmr-tag" id="tag-mmr_core"></span></label>
                            <input type="number" id="mmr_core" name="mmr_core" class="inp" placeholder="Ej. 4500"
                                   value="<?= (int) $old['mmr_core'] ?>" min="0" max="15000" inputmode="numeric">
                        </div>
                        <div class="field">
                            <label class="lbl" for="mmr_support">🛡️ MMR Support <span class="mmr-tag" id="tag-mmr_support"></span></label>
                            <input type="number" id="mmr_support" name="mmr_support" class="inp" placeholder="Ej. 4200"
                                   value="<?= (int) $old['mmr_support'] ?>" min="0" max="15000" inputmode="numeric">
                        </div>
                    </div>
                    <div class="note">¿Sin calibrar? Déjalo en 0.</div>
                    <div class="msg" id="msg-mmr"></div>
                </div>

                <div class="sub-block" id="seccion-csgo" <?= $juega_csgo_ui ? '' : 'hidden' ?>>
                    <h3 class="sub-title"><img src="<?= h($catalogo_juegos['csgo']['logo']) ?>" alt="">Counter-Strike 2</h3>
                    <label class="lbl" style="font-family:var(--font-display);font-size:.86rem;letter-spacing:.05em;text-transform:uppercase;margin-bottom:8px;display:block">🎯 Rango o nivel</label>
                    <div class="pick-row col">
                        <?php foreach ($csgo_rangos_validos as $i => $rango): $rid = 'cs_rango_' . $i; ?>
                            <div class="pick">
                                <input type="radio" name="csgo_rango" value="<?= h($rango) ?>" id="<?= $rid ?>" <?= $old['csgo_rango'] === $rango ? 'checked' : '' ?>>
                                <label for="<?= $rid ?>"><?= h($rango) ?><small><?= h($sub_rango[$rango] ?? '') ?></small></label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="msg" id="msg-cs-rango"></div>

                    <label class="lbl" style="font-family:var(--font-display);font-size:.86rem;letter-spacing:.05em;text-transform:uppercase;margin:6px 0 8px;display:block">🔫 Rol principal</label>
                    <div class="pick-row">
                        <?php foreach ($csgo_roles_validos as $i => $crol): $rid = 'cs_rol_' . $i; ?>
                            <div class="pick">
                                <input type="radio" name="csgo_rol" value="<?= h($crol) ?>" id="<?= $rid ?>" <?= $old['csgo_rol'] === $crol ? 'checked' : '' ?>>
                                <label for="<?= $rid ?>"><?= h($crol) ?></label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="msg" id="msg-cs-rol"></div>
                </div>
            </div>

            <!-- Paso 4 · Acceso -->
            <div class="step" data-step="acceso">
                <h2 class="step-q">Asegura tu cuenta</h2>
                <p class="step-hint">Tu contraseña protege tu billetera. Mínimo 8 caracteres.</p>
                <div class="fgrid">
                    <div class="field">
                        <label class="lbl" for="password">Contraseña</label>
                        <div class="inp-wrap">
                            <input type="password" id="password" name="password" class="inp" placeholder="Mínimo 8 caracteres"
                                   minlength="8" autocomplete="new-password" required>
                            <button type="button" class="eye" data-for="password" aria-label="Mostrar contraseña"><i class="bi bi-eye"></i></button>
                        </div>
                        <div class="strength" id="strength" data-lvl="0"><i></i><i></i><i></i><i></i></div>
                        <div class="strength-txt" id="strength-txt">Escribe una contraseña</div>
                        <div class="msg" id="msg-pass"></div>
                    </div>
                    <div class="field">
                        <label class="lbl" for="confirm_password">Confirma tu contraseña</label>
                        <div class="inp-wrap">
                            <input type="password" id="confirm_password" name="confirm_password" class="inp" placeholder="Repite tu contraseña"
                                   minlength="8" autocomplete="new-password" required>
                            <button type="button" class="eye" data-for="confirm_password" aria-label="Mostrar contraseña"><i class="bi bi-eye"></i></button>
                        </div>
                        <div class="msg" id="msg-pass2"></div>
                    </div>
                    <div class="field full">
                        <label class="lbl" for="codigo_referido">Código de referido <small>(opcional)</small></label>
                        <input type="text" id="codigo_referido" name="codigo_referido" class="inp" placeholder="¿Te invitó alguien? Escribe su código"
                               value="<?= h($old['codigo_referido']) ?>" maxlength="50" autocomplete="off">
                    </div>
                    <div class="field full">
                        <label class="terms">
                            <input type="checkbox" id="terms" name="terms" value="1" required>
                            <span class="box">✓</span>
                            <span class="t">Tengo 18 años de edad o más, he leído y aceptado los Términos y Condiciones y la Política de Privacidad.</span>
                        </label>
                        <div class="msg" id="msg-terms"></div>
                    </div>
                </div>
            </div>

            <div class="reg-nav">
                <button type="button" class="btn-back" id="btn-back" hidden>← Atrás</button>
                <button type="button" class="btn-next" id="btn-next">Continuar →</button>
                <button type="submit" class="btn-go" id="btn-go" hidden>CREAR CUENTA 🦈</button>
            </div>
        </form>

        <div class="reg-foot">¿Ya tienes una cuenta? <a href="login.php">Inicia sesión aquí</a></div>
    </section>
</div>
</div>

<noscript>
    <style>
        .reg .step { display: block !important; margin-bottom: 30px; }
        .reg .sub-block[hidden] { display: block !important; }
        .reg .reg-nav .btn-next, .reg .reg-nav .btn-back, .reg .depth { display: none !important; }
        .reg .btn-go[hidden] { display: inline-block !important; }
    </style>
</noscript>

<script src="<?= BASE_URL ?>/assets/js/registro.js?v=<?= $v_js ?>"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
