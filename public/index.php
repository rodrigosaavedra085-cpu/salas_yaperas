<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/header.php';

$mensaje = $_GET['msg'] ?? '';
?>

<div class="container my-4">

    <?php if ($mensaje): ?>
        <div class="alert alert-info alert-dismissible fade show bg-dark text-white border-secondary"
             role="alert">
            <?= htmlspecialchars($mensaje) ?>

            <button type="button"
                    class="btn-close btn-close-white"
                    data-bs-dismiss="alert"
                    aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php require_once __DIR__ . '/../includes/salas_listado.php'; ?>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>