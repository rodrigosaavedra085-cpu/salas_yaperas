<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';

// Valores por defecto
$saldo_usuario     = 0.00;
$nombre_usuario    = 'Invitado';
$avatar_usuario    = null;
$mmr_core          = 0;
$mmr_support       = 0;
$steam_vinculado   = false;
$discord_vinculado = false;
$rol_usuario      = '';

if (isset($_SESSION['usuario_id'])) {
    try {
        $user_data = usuario_actual($pdo);

        if ($user_data) {
            $saldo_usuario     = floatval($user_data['saldo'] ?? 0);
            $nombre_usuario    = !empty($user_data['nickname']) ? $user_data['nickname'] : 'Usuario';
            $avatar_usuario    = !empty($user_data['avatar']) ? $user_data['avatar'] : null;
            $mmr_core          = (int) ($user_data['mmr_core'] ?? 0);
            $mmr_support       = (int) ($user_data['mmr_support'] ?? 0);
            $steam_vinculado   = !empty($user_data['steam_id']);
            $discord_vinculado = !empty($user_data['discord_id']);
            $rol_usuario       = (string) ($user_data['rol'] ?? 'cliente');
        }
    } catch (Exception $e) {
        // Si falla la conexión, se mantienen los valores por defecto
    }
}

// Versión del CSS/JS para que el navegador no use una copia vieja
$v_css = @filemtime(__DIR__ . '/../public/assets/css/layout.css') ?: 1;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>La Pecera - Dota 2 Esports</title>
    <link rel="icon" type="image/png" href="/assets/images/favicon.png?v=1">
    <link rel="shortcut icon" href="/favicon.ico?v=1">

    <!-- Bootstrap 5 + iconos -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- Estilos del proyecto -->
    <link rel="stylesheet" href="/assets/css/style.css">
    <link rel="stylesheet" href="/assets/css/layout.css?v=<?= $v_css ?>">
</head>
<body class="text-light">

<div class="app-layout">

    <!-- 1. Menú Lateral (Sidebar) -->
    <?php require_once __DIR__ . '/sidebar.php'; ?>

    <!-- 2. Contenedor Derecho (Top Navbar + Contenido Principal) -->
    <div class="main-wrapper">

        <!-- Barra Superior -->
        <header class="top-navbar">

            <a href="/index.php" class="top-logo-area">
                <img src="/assets/images/logo-icono.png?v=1" alt="" width="34" height="34" style="border-radius:8px;">
                <span class="top-logo-text">LA PECERA</span>
            </a>

            <div class="d-flex align-items-center gap-3">
                <?php if (isset($_SESSION['usuario_id'])): ?>

                    <!-- Saldo -->
                    <div class="wallet-badge">
                        <span class="text-muted small fw-bold">SALDO:</span>
                        <span class="balance-amount">S/ <?= number_format($saldo_usuario, 2) ?></span>
                        <a href="/billetera/recargar.php" class="btn-top-recharge">+ RECARGAR</a>
                    </div>

                    <!-- Menú desplegable del usuario -->
                    <div class="user-menu" id="userMenu">
                        <button type="button" class="user-profile-btn" id="userMenuBtn" aria-haspopup="true" aria-expanded="false">
                            <div class="user-avatar-placeholder">
                                <?php if ($avatar_usuario): ?>
                                    <img src="<?= h($avatar_usuario) ?>" alt="">
                                <?php else: ?>
                                    <?= h(strtoupper(substr($nombre_usuario, 0, 1))) ?>
                                <?php endif; ?>
                            </div>
                            <span class="fw-bold small"><?= h($nombre_usuario) ?></span>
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
                                    <div class="dd-header-name"><?= h($nombre_usuario) ?></div>
                                    <div class="dd-header-mmr">
                                        Core <strong><?= $mmr_core ?></strong> · Support <strong><?= $mmr_support ?></strong>
                                    </div>
                                </div>
                            </div>

                            <a href="/cuenta/perfil.php" role="menuitem">
                                <i class="bi bi-person-circle"></i> Ver perfil
                            </a>
                            <a href="/cuenta/configuracion.php" role="menuitem">
                                <i class="bi bi-gear"></i> Configuración de la cuenta
                            </a>
                            <a href="/cuenta/steam.php" role="menuitem">
                                <i class="bi bi-steam"></i> Steam
                                <?php if ($steam_vinculado): ?>
                                    <span class="dd-badge ok">VINCULADO</span>
                                <?php else: ?>
                                    <span class="dd-badge pendiente">VINCULAR</span>
                                <?php endif; ?>
                            </a>
                            <a href="/cuenta/discord.php" role="menuitem">
                                <i class="bi bi-discord"></i> Discord
                                <?php if ($discord_vinculado): ?>
                                    <span class="dd-badge ok">VINCULADO</span>
                                <?php else: ?>
                                    <span class="dd-badge pendiente">VINCULAR</span>
                                <?php endif; ?>
                            </a>
                            <a href="/billetera/historial.php" role="menuitem">
                                <i class="bi bi-clock-history"></i> Historial de movimientos
                            </a>
                            <a href="/billetera/retirar.php" role="menuitem">
                                <i class="bi bi-bank"></i> Retirar
                            </a>

                            <?php if (in_array($rol_usuario, ['admin', 'mod'], true)): ?>
                                <div class="dd-sep"></div>
                                <a href="/admin/index.php" role="menuitem">
                                    <i class="bi bi-shield-lock"></i> Panel de administración
                                    <span class="dd-badge ok"><?= $rol_usuario === 'admin' ? 'ADMIN' : 'MOD' ?></span>
                                </a>
                            <?php endif; ?>

                            <div class="dd-sep"></div>

                            <a href="/auth/logout.php" role="menuitem" class="danger">
                                <i class="bi bi-box-arrow-right"></i> Cerrar sesión
                            </a>
                        </div>
                    </div>

                <?php else: ?>
                    <a href="/auth/login.php" class="btn btn-outline-info btn-sm fw-bold">Iniciar Sesión</a>
                    <a href="/auth/register.php" class="btn btn-info btn-sm fw-bold text-dark">Registrarse</a>
                <?php endif; ?>
            </div>

        </header>

        <!-- Área donde se renderizan las páginas -->
        <div class="main-content-area">
            <main class="container-fluid">
