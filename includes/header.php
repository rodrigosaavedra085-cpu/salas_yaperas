<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';

// Valores por defecto
$saldo_usuario = 0.00;
$saldo_bono_usuario = 0.00;
$nombre_usuario = 'Invitado';
$avatar_usuario = null;
$mmr_core = 0;
$mmr_support = 0;
$steam_vinculado = false;
$discord_vinculado = false;
$rol_usuario = '';

if (isset($_SESSION['usuario_id'])) {
    try {
        $user_data = usuario_actual($pdo);

        if ($user_data) {
            $saldo_usuario = floatval($user_data['saldo'] ?? 0);
            $saldo_bono_usuario = floatval($user_data['saldo_bono'] ?? 0);
            $nombre_usuario = !empty($user_data['nickname'])
                ? $user_data['nickname'] : 'Usuario';
            $avatar_usuario = !empty($user_data['avatar'])
                ? $user_data['avatar'] : null;
            $mmr_core = (int) ($user_data['mmr_core'] ?? 0);
            $mmr_support = (int) ($user_data['mmr_support'] ?? 0);
            $steam_vinculado = !empty($user_data['steam_id']);
            $discord_vinculado = !empty($user_data['discord_id']);
            $rol_usuario = (string) ($user_data['rol'] ?? 'cliente');
        }
    } catch (Exception $e) {
        error_log($e->getMessage());
    }
}

// Versión del CSS
$v_css = @filemtime(
    __DIR__ . '/../public/assets/css/layout.css'
) ?: 1;

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>La Pecera - Salas de Esports</title>

    <link rel="icon" type="image/png"
          href="<?= BASE_URL ?>/assets/images/favicon.png?v=2">

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/style.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/layout.css?v=<?= $v_css ?>">
</head>

<body class="text-light">

<div class="app-layout">

    <?php require_once __DIR__ . '/sidebar.php'; ?>

    <div class="main-wrapper">

        <header class="top-navbar">

            <a href="<?= BASE_URL ?>/index.php" class="top-logo-area">
                <img
                    src="<?= BASE_URL ?>/assets/images/logo-icono.png?v=2"
                    alt="La Pecera"
                    width="34"
                    height="34"
                    style="border-radius:8px;"
                >
                <span class="top-logo-text">LA PECERA</span>
            </a>

            <div class="d-flex align-items-center gap-3">

                <?php if (isset($_SESSION['usuario_id'])): ?>

                    <div class="wallet-badge">
                        <span class="text-muted small fw-bold">SALDO:</span>
                        <span class="balance-amount">
                            S/ <?= number_format($saldo_usuario, 2) ?>
                        </span>
                        <?php if ($saldo_bono_usuario > 0): ?>
                            <span class="text-muted small fw-bold" title="Solo para jugar. Si ganas, se convierte en saldo retirable.">🎁 BONO:</span>
                            <span class="balance-amount" style="color:#c4b5fd;">S/ <?= number_format($saldo_bono_usuario, 2) ?></span>
                        <?php endif; ?>
                        <a href="<?= BASE_URL ?>/billetera/recargar.php"
                           class="btn-top-recharge">+ RECARGAR</a>
                    </div>

                    <div class="user-menu" id="userMenu">

                        <button type="button"
                                class="user-profile-btn"
                                id="userMenuBtn"
                                aria-haspopup="true"
                                aria-expanded="false">

                            <div class="user-avatar-placeholder">
                                <?php if ($avatar_usuario): ?>
                                    <img src="<?= h($avatar_usuario) ?>" alt="">
                                <?php else: ?>
                                    <?= h(strtoupper(substr($nombre_usuario, 0, 1))) ?>
                                <?php endif; ?>
                            </div>

                            <span class="fw-bold small">
                                <?= h($nombre_usuario) ?>
                            </span>

                            <i class="bi bi-chevron-down user-caret"></i>
                        </button>

                        <div class="user-dropdown" role="menu">

                            <div class="dd-header">

                                <div class="user-avatar-placeholder">
                                    <?php if ($avatar_usuario): ?>
                                        <img src="<?= h($avatar_usuario) ?>" alt="">
                                    <?php else: ?>
                                        <?= h(strtoupper(substr($nombre_usuario, 0, 1))) ?>
                                    <?php endif; ?>
                                </div>

                                <div>
                                    <div class="dd-header-name">
                                        <?= h($nombre_usuario) ?>
                                    </div>

                                    <div class="dd-header-mmr">
                                        Core <strong><?= $mmr_core ?></strong>
                                        · Support <strong><?= $mmr_support ?></strong>
                                    </div>
                                </div>
                            </div>

                            <a href="<?= BASE_URL ?>/cuenta/perfil.php" role="menuitem">
                                <i class="bi bi-person-circle"></i> Ver perfil
                            </a>

                            <a href="<?= BASE_URL ?>/cuenta/configuracion.php" role="menuitem">
                                <i class="bi bi-gear"></i> Configuración de la cuenta
                            </a>

                            <a href="<?= BASE_URL ?>/cuenta/steam.php" role="menuitem">
                                <i class="bi bi-steam"></i> Steam
                                <span class="dd-badge <?= $steam_vinculado ? 'ok' : 'pendiente' ?>">
                                    <?= $steam_vinculado ? 'VINCULADO' : 'VINCULAR' ?>
                                </span>
                            </a>

                            <a href="<?= BASE_URL ?>/cuenta/discord.php" role="menuitem">
                                <i class="bi bi-discord"></i> Discord
                                <span class="dd-badge <?= $discord_vinculado ? 'ok' : 'pendiente' ?>">
                                    <?= $discord_vinculado ? 'VINCULADO' : 'VINCULAR' ?>
                                </span>
                            </a>

                            <a href="<?= BASE_URL ?>/billetera/historial.php" role="menuitem">
                                <i class="bi bi-clock-history"></i> Historial de movimientos
                            </a>

                            <a href="<?= BASE_URL ?>/billetera/retirar.php" role="menuitem">
                                <i class="bi bi-bank"></i> Retirar
                            </a>

                            <?php if (in_array($rol_usuario, ['admin', 'mod'], true)): ?>

                                <div class="dd-sep"></div>

                                <a href="<?= BASE_URL ?>/admin/index.php" role="menuitem">
                                    <i class="bi bi-shield-lock"></i>
                                    Panel de administración

                                    <span class="dd-badge ok">
                                        <?= $rol_usuario === 'admin' ? 'ADMIN' : 'MOD' ?>
                                    </span>
                                </a>

                            <?php endif; ?>

                            <div class="dd-sep"></div>

                            <a href="<?= BASE_URL ?>/auth/logout.php"
                               role="menuitem" class="danger">
                                <i class="bi bi-box-arrow-right"></i>
                                Cerrar sesión
                            </a>

                        </div>
                    </div>

                <?php else: ?>

                    <a href="<?= BASE_URL ?>/auth/login.php"
                       class="btn btn-outline-info btn-sm fw-bold">
                        Iniciar Sesión
                    </a>

                    <a href="<?= BASE_URL ?>/auth/register.php"
                       class="btn btn-info btn-sm fw-bold text-dark">
                        Registrarse
                    </a>

                <?php endif; ?>

            </div>
        </header>

        <div class="main-content-area">
            <main class="container-fluid">
