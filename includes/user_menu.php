<?php
// Espera la variable $nombre_usuario (la define header.php)
$inicial = strtoupper(substr($nombre_usuario ?? 'U', 0, 1));
?>
<style>
    .user-menu { position: relative; }

    .user-menu .user-profile-btn {
        cursor: pointer;
        font-family: inherit;
    }
    .user-menu .user-caret { transition: transform .2s; font-size: .7rem; opacity: .7; }
    .user-menu.open .user-caret { transform: rotate(180deg); }
    .user-menu.open .user-profile-btn { border-color: #00ffcc; }

    .user-dropdown {
        position: absolute;
        right: 0;
        top: calc(100% + 10px);
        min-width: 270px;
        padding: 8px;
        background: #0d1b1f;
        border: 1px solid rgba(0, 255, 204, 0.25);
        border-radius: 14px;
        box-shadow: 0 12px 32px rgba(0, 0, 0, .6);
        opacity: 0;
        visibility: hidden;
        transform: translateY(-8px);
        transition: opacity .18s, transform .18s, visibility .18s;
        z-index: 2000;
    }
    .user-menu.open .user-dropdown {
        opacity: 1;
        visibility: visible;
        transform: translateY(0);
    }

    .user-dropdown a {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 11px 14px;
        border-radius: 10px;
        color: #e8f1f2;
        text-decoration: none;
        font-size: .9rem;
        font-weight: 600;
    }
    .user-dropdown a:hover { background: rgba(0, 255, 204, .12); color: #00ffcc; }
    .user-dropdown a.danger:hover { background: rgba(255, 70, 70, .15); color: #ff6b6b; }
    .user-dropdown .dd-sep { height: 1px; background: rgba(255,255,255,.08); margin: 6px 4px; }
</style>

<div class="user-menu" id="userMenu">
    <button type="button" class="user-profile-btn" id="userMenuBtn" aria-haspopup="true" aria-expanded="false">
        <div class="user-avatar-placeholder"><?= $inicial ?></div>
        <span class="fw-bold small"><?= htmlspecialchars($nombre_usuario) ?></span>
        <i class="bi bi-chevron-down user-caret"></i>
    </button>

    <div class="user-dropdown" role="menu">
        <a href="<?= BASE_URL ?>/cuenta/perfil.php" role="menuitem"><i class="bi bi-person-circle"></i> Ver perfil</a>
        <a href="<?= BASE_URL ?>/cuenta/configuracion.php" role="menuitem"><i class="bi bi-gear"></i> Configuración de la cuenta</a>
        <a href="<?= BASE_URL ?>/auth/steam.php" role="menuitem"><i class="bi bi-steam"></i> Steam</a>
        <a href="<?= BASE_URL ?>/cuenta/discord.php" role="menuitem"><i class="bi bi-discord"></i> Discord</a>
        <a href="<?= BASE_URL ?>/billetera/retirar.php" role="menuitem"><i class="bi bi-bank"></i> Retirar</a>
        <div class="dd-sep"></div>
        <a href="<?= BASE_URL ?>/auth/logout.php" role="menuitem" class="danger"><i class="bi bi-box-arrow-right"></i> Cerrar sesión</a>
    </div>
</div>

<script>
(function () {
    const menu = document.getElementById('userMenu');
    const btn  = document.getElementById('userMenuBtn');
    if (!menu || !btn) return;

    btn.addEventListener('click', function (e) {
        e.stopPropagation();
        const abierto = menu.classList.toggle('open');
        btn.setAttribute('aria-expanded', abierto);
    });
    document.addEventListener('click', function (e) {
        if (!menu.contains(e.target)) menu.classList.remove('open');
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') menu.classList.remove('open');
    });
})();
</script>