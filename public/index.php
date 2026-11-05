<?php
// 1. Iniciar sesión y cargar dependencias
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/header.php'; // El header ya incluye el navbar por dentro

// Verificar si hay algún mensaje temporal (por ejemplo, al unirse o crear sala)
$mensaje = isset($_GET['msg']) ? $_GET['msg'] : '';
?>

<div class="container my-4">
    
    <!-- Mensaje de alerta opcional -->
    <?php if ($mensaje): ?>
        <div class="alert alert-info alert-dismissible fade show bg-dark text-white border-secondary" role="alert">
            <?= htmlspecialchars($mensaje) ?>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Banner de Bienvenida / Identidad Tiburoncín -->
    <div class="p-4 mb-4 rounded border border-secondary" style="background: linear-gradient(145deg, #0b1726, #07121f);">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h1 class="text-cyan fw-bold mb-2">🦈 La Pecera - Dota 2</h1>
                <p class="text-muted mb-0">Compite, apuesta de forma segura y demuestra tu nivel en el arrecife. Entra a una sala o crea la tuya propia.</p>
            </div>
            <div class="col-md-4 text-md-end mt-3 mt-md-0">
                <a href="/salas/crear.php" class="btn btn-warning fw-bold px-4 py-2 text-dark">
                    + Crear Sala de Apuesta
                </a>
            </div>
        </div>
    </div>

    <!-- Cargar el listado de salas con el nuevo diseño horizontal -->
    <?php require_once '../includes/salas_listado.php'; ?>

</div>

<?php require_once '../includes/footer.php'; ?>