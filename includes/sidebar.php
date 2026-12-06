<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$pagina_actual = basename($_SERVER['PHP_SELF']);
$rol_sidebar   = (isset($pdo) && isset($_SESSION['usuario_id'])) ? rol_actual($pdo) : '';
$es_staff_sb   = in_array($rol_sidebar, ['admin', 'mod'], true);
$ruta_actual   = $_SERVER['PHP_SELF'];
?>

<style>
    /* Estilos del Sidebar Gamer / Tiburoncin */
    .sidebar-wrapper {
        width: 260px;
        min-height: 100vh;
        background: #0d1117;
        border-right: 1px solid rgba(0, 255, 204, 0.15);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        padding: 20px 15px;
    }

    .brand-logo {
        display: flex;
        align-items: center;
        gap: 10px;
        text-decoration: none;
        padding-bottom: 15px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    }

    /* Logo animado (GIF): el fondo ya está fusionado con el color del sidebar */
    .brand-logo {
        flex-direction: column;
        align-items: center;
        gap: 0;
    }

    .brand-img {
        display: block;
        width: 100%;
        max-width: 230px;
        height: auto;
        margin: 0 auto;
    }

    .brand-wordmark {
        display: flex;
        flex-direction: column;
        align-items: center;
        line-height: 1;
        margin-top: -6px;
        user-select: none;
    }

    .brand-wordmark .wm-la {
        font-weight: 800;
        font-size: 0.8rem;
        letter-spacing: 6px;
        text-indent: 6px;
        color: #38bdf8;
    }

    .brand-wordmark .wm-pecera {
        font-weight: 900;
        font-size: 1.9rem;
        letter-spacing: 2px;
        color: #ffffff;
    }

    .brand-icon {
        font-size: 1.8rem;
        background: linear-gradient(135deg, #00f2fe, #4facfe);
        -webkit-background-clip: text;
        background-clip: text;
        -webkit-text-fill-color: transparent;
    }

    .brand-title {
        font-weight: 900;
        font-size: 1.2rem;
        color: #ffffff;
        letter-spacing: 0.5px;
        margin: 0;
    }

    .menu-category {
        font-size: 0.7rem;
        font-weight: 800;
        color: #00ffcc;
        text-transform: uppercase;
        letter-spacing: 1px;
        margin-top: 20px;
        margin-bottom: 8px;
        padding-left: 10px;
    }

    .nav-sidebar .nav-link {
        color: #94a3b8;
        font-weight: 600;
        font-size: 0.95rem;
        padding: 10px 14px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        gap: 12px;
        transition: all 0.2s ease;
        margin-bottom: 4px;
        text-decoration: none;
    }

    .nav-sidebar .nav-link:hover {
        color: #ffffff;
        background: rgba(255, 255, 255, 0.05);
        transform: translateX(3px);
    }

    .nav-sidebar .nav-link.active {
        color: #000000;
        background: linear-gradient(135deg, #00f2fe, #00ffcc);
        font-weight: 800;
        box-shadow: 0 0 15px rgba(0, 255, 204, 0.4);
    }

    /* Botón Discord */
    .btn-discord {
        background: #5865F2;
        color: #ffffff !important;
        font-weight: 800;
        font-size: 0.9rem;
        border-radius: 14px;
        padding: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        text-decoration: none;
        box-shadow: 0 4px 15px rgba(88, 101, 242, 0.3);
        transition: all 0.2s ease;
    }

    .btn-discord:hover {
        background: #4752C4;
        transform: translateY(-2px);
        box-shadow: 0 6px 20px rgba(88, 101, 242, 0.5);
    }
</style>

<div class="sidebar-wrapper">
    <div>
        <!-- Logo / Marca Principal -->
        <a href="<?= BASE_URL ?>/index.php" class="brand-logo" aria-label="La Pecera - Inicio">
            <picture>
                <!-- Si la persona tiene activado "reducir movimiento", se muestra el logo sin animar -->
                <source media="(prefers-reduced-motion: reduce)" srcset="<?= BASE_URL ?>/assets/images/logo-la-pecera-estatico.png?v=3">
                <img src="<?= BASE_URL ?>/assets/images/logo-la-pecera.gif?v=3" alt="" class="brand-img" width="460" height="266">
            </picture>
            <span class="brand-wordmark" aria-hidden="true">
                <span class="wm-la">LA</span>
                <span class="wm-pecera">PECERA</span>
            </span>
        </a>

        <ul class="nav nav-pills flex-column nav-sidebar mt-3">

            <div class="menu-category">JUGAR</div>

            <li class="nav-item">
                <a href="<?= BASE_URL ?>/index.php" class="nav-link <?= (basename($ruta_actual) === 'index.php') ? 'active' : '' ?>">
                    <span>⚔️</span> Salas Activas
                </a>
            </li>

            <?php if (isset($_SESSION['usuario_id'])): ?>
                <li class="nav-item">
                    <a href="<?= BASE_URL ?>/salas/crear.php" class="nav-link <?= ($pagina_actual === 'crear.php') ? 'active' : '' ?>">
                        <span>➕</span> Crear Sala
                    </a>
                </li>
            <?php endif; ?>

            <div class="menu-category">ECONOMÍA</div>

            <li class="nav-item">
                <a href="<?= BASE_URL ?>/billetera/recargar.php" class="nav-link <?= ($pagina_actual === 'recargar.php') ? 'active' : '' ?>">
                    <span>💳</span> Mi Billetera
                </a>
            </li>

            <?php if (isset($_SESSION['usuario_id'])): ?>
                <li class="nav-item">
                    <a href="<?= BASE_URL ?>/billetera/historial.php" class="nav-link <?= ($pagina_actual === 'historial.php') ? 'active' : '' ?>">
                        <span>📜</span> Movimientos
                    </a>
                </li>
            <?php endif; ?>

            <!-- Opción Tienda -->
            <li class="nav-item">
                <a href="<?= BASE_URL ?>/tienda/index.php" class="nav-link d-flex justify-content-between align-items-center">
                    <div>
                        <span>🛒</span> Tienda
                    </div>
                    <span class="badge bg-warning text-dark px-2 py-1" style="font-size: 0.65rem;">PRÓXIMAMENTE</span>
                </a>
            </li>

            <div class="menu-category">COMUNIDAD</div>

            <li class="nav-item">
                <a href="<?= BASE_URL ?>/baneados.php" class="nav-link <?= ($pagina_actual === 'baneados.php') ? 'active' : '' ?>">
                    <span>🚫</span> Baneados
                </a>
            </li>

            <?php if ($es_staff_sb): ?>
                <div class="menu-category">ADMINISTRACIÓN</div>

                <li class="nav-item">
                    <a href="<?= BASE_URL ?>/admin/usuarios.php" class="nav-link <?= in_array($pagina_actual, ['usuarios.php', 'usuario.php'], true) ? 'active' : '' ?>">
                        <span>👥</span> Usuarios
                    </a>
                </li>

                <li class="nav-item">
                    <a href="<?= BASE_URL ?>/admin/index.php" class="nav-link <?= (str_ends_with($ruta_actual, '/admin/index.php')) ? 'active' : '' ?>">
                        <span>👑</span> Panel de control
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?= BASE_URL ?>/admin/aprobar_recargas.php" class="nav-link <?= ($pagina_actual === 'aprobar_recargas.php') ? 'active' : '' ?>">
                        <span>✅</span> Validar recargas
                    </a>
                </li>
                <?php if ($rol_sidebar === 'admin'): ?>
                    <li class="nav-item">
                        <a href="<?= BASE_URL ?>/admin/aprobar_retiros.php" class="nav-link <?= ($pagina_actual === 'aprobar_retiros.php') ? 'active' : '' ?>">
                            <span>🏦</span> Pagar retiros
                        </a>
                    </li>
                <?php endif; ?>
            <?php endif; ?>

            <div class="menu-category">CUENTA</div>

            <?php if (!isset($_SESSION['usuario_id'])): ?>
                <li class="nav-item">
                    <a href="<?= BASE_URL ?>/auth/login.php" class="nav-link">
                        <span>🔑</span> Iniciar Sesión
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?= BASE_URL ?>/auth/register.php" class="nav-link">
                        <span>📝</span> Registrarse
                    </a>
                </li>
            <?php else: ?>
                <li class="nav-item">
                    <a href="<?= BASE_URL ?>/auth/logout.php" class="nav-link text-danger">
                        <span>🚪</span> Cerrar Sesión
                    </a>
                </li>
            <?php endif; ?>

        </ul>
    </div>

    <!-- Comunidad Discord Real -->
    <div class="pt-3 border-top border-secondary border-opacity-25">
        <a href="https://discord.gg/KVvvHDNYB" target="_blank" class="btn-discord">
            <svg width="20" height="20" fill="currentColor" viewBox="0 0 16 16">
                <path d="M13.545 2.907a13.227 13.227 0 0 0-3.257-1.011.05.05 0 0 0-.052.025c-.141.25-.297.577-.406.833a12.19 12.19 0 0 0-3.658 0 8.258 8.258 0 0 0-.412-.833.051.051 0 0 0-.052-.025-1.125.194-2.22.534-3.257 1.011a.041.041 0 0 0-.021.018C.356 6.024-.213 9.047.066 12.032c.001.014.01.028.021.037a13.276 13.276 0 0 0 3.995 2.02.05.05 0 0 0 .056-.019c.308-.42.582-.863.818-1.329a.05.05 0 0 0-.01-.059.051.051 0 0 0-.018-.011 8.875 8.875 0 0 1-1.248-.595.05.05 0 0 1-.02-.066.051.051 0 0 1 .015-.019c.084-.063.168-.129.248-.195a.05.05 0 0 1 .051-.007c2.619 1.196 5.454 1.196 8.041 0a.05.05 0 0 1 .053.007c.08.066.164.132.248.195a.051.051 0 0 1-.004.085 8.254 8.254 0 0 1-1.249.594.05.05 0 0 0-.03.03.052.052 0 0 0 .003.041c.24.465.515.909.817 1.329a.05.05 0 0 0 .056.019 13.235 13.235 0 0 0 4.001-2.02.049.049 0 0 0 .021-.037c.334-3.451-.559-6.449-2.366-9.106a.034.034 0 0 0-.02-.019Zm-8.198 7.307c-.789 0-1.438-.724-1.438-1.612 0-.889.637-1.613 1.438-1.613.807 0 1.45.73 1.438 1.613 0 .888-.637 1.612-1.438 1.612Zm5.316 0c-.788 0-1.438-.724-1.438-1.612 0-.889.637-1.613 1.438-1.613.807 0 1.451.73 1.438 1.613 0 .888-.631 1.612-1.438 1.612Z"/>
            </svg>
            Únete al Discord
        </a>
    </div>
</div>