<?php
// public/cuenta/steam.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

requiere_login();

$u = usuario_actual($pdo);
if (!$u) {
    header('Location: ' . BASE_URL . '/auth/logout.php');
    exit;
}

$steam_id = $u['steam_id'] ?? null;

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="yp-page">
    <?php mostrar_flash(); ?>

    <div class="yp-card">
        <h2 class="mb-1"><i class="bi bi-steam"></i> Cuenta de Steam</h2>
        <p class="yp-muted mb-4">Vincula tu Steam para que tu cuenta quede asociada a tu perfil real de Dota 2.</p>

        <?php if ($steam_id): ?>
            <div class="yp-conn">
                <i class="bi bi-steam yp-conn-icon"></i>
                <div class="flex-grow-1">
                    <div class="fw-bold text-white">Steam vinculado</div>
                    <small class="yp-muted">SteamID64: <?= h($steam_id) ?></small>
                </div>
                <a class="yp-btn" target="_blank" rel="noopener"
                   href="https://steamcommunity.com/profiles/<?= h($steam_id) ?>">Ver perfil en Steam</a>
            </div>
            <p class="yp-muted small mt-3 mb-0">
                <i class="bi bi-lock-fill"></i>
                Por seguridad, una vez vinculada la cuenta de Steam no se puede cambiar ni quitar desde aquí.
                Si necesitas cambiarla, contacta a soporte.
            </p>
        <?php else: ?>
            <div class="yp-conn">
                <i class="bi bi-steam yp-conn-icon"></i>
                <div class="flex-grow-1">
                    <div class="fw-bold text-white">Sin vincular</div>
                    <small class="yp-muted">Te llevaremos a Steam para que confirmes tu cuenta. Nunca vemos tu contraseña de Steam.</small>
                </div>
                <a class="yp-btn" href="<?= BASE_URL ?>/auth/steam.php">Vincular con Steam</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
