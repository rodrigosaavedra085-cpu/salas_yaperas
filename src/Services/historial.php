<?php
// public/billetera/historial.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

use App\Services\Billetera;

// Validación de sesión activa (ajusta según tu lógica de login)
if (!isset($_SESSION['usuario_id'])) {
    header("Location: " . BASE_URL . "/auth/login.php");
    exit;
}

$usuario_id = $_SESSION['usuario_id'];
$billeteraService = new Billetera($pdo);

$saldoActual = $billeteraService->obtenerSaldo($usuario_id);
$movimientos = $billeteraService->obtenerHistorialMovimientos($usuario_id);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Historial de Movimientos - Salas Yaperas</title>
    <!-- Incluye tus estilos CSS / Bootstrap aquí -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-dark text-white">
    <div class="container mt-5">
        <h2>📜 Mi Historial de Movimientos</h2>
        <p class="text-muted">Saldo actual disponible: <strong>S/ <?= number_format($saldoActual, 2) ?></strong></p>
        
        <div class="card bg-secondary text-white mt-4">
            <div class="card-body">
                <table class="table table-dark table-striped">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Tipo</th>
                            <th>Monto</th>
                            <th>Saldo Anterior</th>
                            <th>Saldo Resultante</th>
                            <th>Descripción</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($movimientos)): ?>
                            <tr>
                                <td colspan="6" class="text-center">No tienes movimientos registrados todavía.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($movimientos as $mov): ?>
                                <tr>
                                    <td><?= $mov['fecha'] ?></td>
                                    <td>
                                        <span class="badge bg-<?= 
                                            $mov['tipo'] === 'recarga' ? 'success' : 
                                            ($mov['tipo'] === 'premio' ? 'primary' : 
                                            ($mov['tipo'] === 'apuesta' ? 'warning' : 'danger')) 
                                        ?>">
                                            <?= strtoupper($mov['tipo']) ?>
                                        </span>
                                    </td>
                                    <td>S/ <?= number_format($mov['monto'], 2) ?></td>
                                    <td>S/ <?= number_format($mov['saldo_anterior'], 2) ?></td>
                                    <td>S/ <?= number_format($mov['saldo_resultante'], 2) ?></td>
                                    <td><?= htmlspecialchars($mov['descripcion']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>