<?php
// public/auth/baneado.php
// Pantalla que ve un usuario baneado en lugar del resto del sitio.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

requiere_login();
$ban = sancion_vigente($pdo, (int) $_SESSION['usuario_id'], 'ban');
if (!$ban) {
    redirigir('/index.php');   // ya no está baneado (venció o lo levantaron)
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="yp-page" style="max-width:640px;">
    <div class="yp-card text-center">
        <div style="font-size:3rem;">🚫</div>
        <h2 class="mb-2">Tu cuenta está baneada</h2>
        <p class="mb-1">Baneo vigente <strong><?= h(sancion_hasta_texto($ban)) ?></strong>.</p>
        <p class="yp-muted">Motivo: <?= h($ban['motivo']) ?></p>
        <p class="small yp-muted">
            Mientras dure el baneo no puedes entrar a salas ni usar el chat.
            Tu saldo sigue siendo tuyo: puedes revisar tu historial y pedir un retiro (lo revisa un administrador).
        </p>
        <div class="d-flex flex-wrap justify-content-center gap-2 mt-3">
            <a href="<?= BASE_URL ?>/billetera/retirar.php" class="yp-btn">🏦 Retirar saldo</a>
            <a href="<?= BASE_URL ?>/billetera/historial.php" class="yp-btn">📜 Mi historial</a>
            <a href="<?= BASE_URL ?>/baneados.php" class="yp-btn">Lista de baneados</a>
            <a href="<?= BASE_URL ?>/auth/logout.php" class="yp-btn-danger">Cerrar sesión</a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
