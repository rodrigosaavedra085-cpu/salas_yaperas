<?php
// public/cuenta/perfil.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

requiere_login();

$u = usuario_actual($pdo);
if (!$u) {
    header('Location: /auth/logout.php');
    exit;
}
$uid = (int) $u['id'];

$stmt = $pdo->prepare('SELECT COUNT(*) FROM sala_jugadores WHERE usuario_id = ?');
$stmt->execute([$uid]);
$salas_jugadas = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM salas WHERE creador_id = ?');
$stmt->execute([$uid]);
$salas_creadas = (int) $stmt->fetchColumn();

$roles   = array_filter(array_map('trim', explode(',', (string) ($u['rol_principal'] ?? ''))));
$miembro = !empty($u['created_at']) ? date('d/m/Y', strtotime($u['created_at'])) : '-';

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="yp-page">
    <?php mostrar_flash(); ?>

    <!-- Cabecera del perfil -->
    <div class="yp-card">
        <div class="d-flex flex-wrap align-items-center gap-4">
            <div class="user-avatar-placeholder" style="width:84px;height:84px;font-size:2rem;">
                <?php if (!empty($u['avatar'])): ?>
                    <img src="<?= h($u['avatar']) ?>" alt="">
                <?php else: ?>
                    <?= h(strtoupper(substr($u['nickname'], 0, 1))) ?>
                <?php endif; ?>
            </div>
            <div class="flex-grow-1">
                <h2 class="mb-1"><?= h($u['nickname']) ?></h2>
                <div class="yp-muted small mb-2">Miembro desde <?= h($miembro) ?></div>
                <?php foreach ($roles as $rol): ?>
                    <span class="yp-chip"><?= h($rol) ?></span>
                <?php endforeach; ?>
            </div>
            <a href="/cuenta/configuracion.php" class="yp-btn"><i class="bi bi-gear"></i> Editar</a>
        </div>
    </div>

    <!-- Estadísticas -->
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3">
            <div class="yp-stat"><small>MMR Core</small><strong class="text-cyan"><?= (int) $u['mmr_core'] ?></strong></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="yp-stat"><small>MMR Support</small><strong class="text-cyan"><?= (int) $u['mmr_support'] ?></strong></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="yp-stat"><small>Salas jugadas</small><strong><?= $salas_jugadas ?></strong></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="yp-stat"><small>Salas creadas</small><strong><?= $salas_creadas ?></strong></div>
        </div>
    </div>

    <!-- Cuentas conectadas -->
    <div class="yp-card">
        <h3 class="mb-3">Cuentas conectadas</h3>
        <div class="row g-3">
            <div class="col-md-6">
                <div class="yp-conn">
                    <i class="bi bi-steam yp-conn-icon"></i>
                    <div class="flex-grow-1">
                        <div class="fw-bold text-white">Steam</div>
                        <small class="yp-muted"><?= !empty($u['steam_id']) ? h($u['steam_id']) : 'Sin vincular' ?></small>
                    </div>
                    <a href="/cuenta/steam.php" class="text-cyan fw-bold text-decoration-none">
                        <?= !empty($u['steam_id']) ? 'Ver' : 'Vincular' ?>
                    </a>
                </div>
            </div>
            <div class="col-md-6">
                <div class="yp-conn">
                    <i class="bi bi-discord yp-conn-icon"></i>
                    <div class="flex-grow-1">
                        <div class="fw-bold text-white">Discord</div>
                        <small class="yp-muted">
                            <?= !empty($u['discord_id'])
                                ? '@' . h($u['discord_username'] ?? '')
                                : 'Sin vincular' ?>
                        </small>
                    </div>
                    <a href="/cuenta/discord.php" class="text-cyan fw-bold text-decoration-none">
                        <?= !empty($u['discord_id']) ? 'Ver' : 'Vincular' ?>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
