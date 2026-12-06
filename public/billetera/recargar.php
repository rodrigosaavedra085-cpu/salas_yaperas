<?php
require_once '../../config/config.php';
require_once '../../config/database.php';
require_once '../../includes/helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])) {
    header('Location: ' . BASE_URL . '/auth/login.php');
    exit;
}

$usuario_id = $_SESSION['usuario_id'];
$mensaje = '';

// 1. Procesar el POST y redirigir ANTES de enviar cualquier HTML o header.php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $monto = floatval($_POST['monto'] ?? 0);

    if (!csrf_valido()) {
        $mensaje = 'Sesión expirada. Inténtalo de nuevo.';
    } elseif ($monto > 0 && $monto <= 5000) {
        try {
            $stmt = $pdo->prepare("INSERT INTO recargas (usuario_id, monto, codigo_operacion, voucher_imagen, estado, created_at) VALUES (?, ?, NULL, NULL, 'pendiente', NOW())");
            $stmt->execute([$usuario_id, $monto]);
            $recarga_id = $pdo->lastInsertId();

            header("Location: pagar_qr.php?id=" . $recarga_id);
            exit;
        } catch (Exception $e) {
            $mensaje = "Error al generar la orden: " . $e->getMessage();
        }
    } else {
        $mensaje = "Por favor ingresa un monto válido (mayor a 0 y hasta S/ 5000).";
    }
}

// 2. Cargamos el header HTML
require_once '../../includes/header.php';
?>

<style>
    /* Forzar alto contraste en la barra superior (Saldo y etiquetas del navbar) */
    header span, header div, .navbar span, .navbar div, [class*="saldo"] {
        color: #ffffff !important;
        opacity: 1 !important;
    }
    header .text-muted, .navbar .text-muted {
        color: #94a3b8 !important; /* Plata brillante para textos atenuados */
    }

    .deposit-modal-card {
        background: #121824;
        border: 1px solid rgba(0, 255, 204, 0.25);
        border-radius: 24px;
        box-shadow: 0 20px 50px rgba(0, 0, 0, 0.8);
        color: #ffffff;
    }
    .currency-selector {
        background: #1a2232;
        border-radius: 12px;
        padding: 10px 16px;
        font-weight: 600;
        font-size: 0.95rem;
        color: #e2e8f0;
        border: 1px solid rgba(255, 255, 255, 0.1);
    }
    .label-high-contrast {
        color: #00ffcc !important;
        font-size: 0.85rem;
        font-weight: 800;
        letter-spacing: 0.5px;
    }
    .form-control-casino {
        background: #1a2232 !important;
        border: 1px solid rgba(255, 255, 255, 0.2) !important;
        color: #ffffff !important;
        border-radius: 12px !important;
        padding: 14px 16px !important;
        font-weight: 600;
    }
    .form-control-casino:focus {
        border-color: #00ffcc !important;
        box-shadow: 0 0 10px rgba(0, 255, 204, 0.4) !important;
    }
    .chip-amount {
        background: #1a2232;
        border: 1px solid rgba(0, 255, 204, 0.3);
        color: #ffffff;
        border-radius: 10px;
        padding: 12px 5px;
        font-weight: 800;
        font-size: 0.95rem;
        transition: all 0.2s ease;
    }
    .chip-amount:hover {
        background: #00ffcc;
        color: #000000;
        border-color: #00ffcc;
    }
    .btn-deposit-main {
        background: linear-gradient(135deg, #00c853, #00e676);
        border: none;
        color: #000000;
        font-weight: 900;
        font-size: 1.1rem;
        padding: 14px;
        border-radius: 14px;
        letter-spacing: 0.8px;
        box-shadow: 0 4px 18px rgba(0, 230, 118, 0.4);
        transition: all 0.2s ease;
    }
    .btn-deposit-main:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 25px rgba(0, 230, 118, 0.6);
        color: #000000;
    }
    .history-card {
        background: #121824;
        border: 1px solid rgba(255, 255, 255, 0.1);
        border-radius: 20px;
    }
</style>

<div class="container my-4">
    <div class="row justify-content-center">
        <div class="col-lg-5 col-md-7">
            
            <div class="card deposit-modal-card p-4 p-md-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h4 class="fw-bold mb-0 text-white">Nueva Recarga</h4>
                    <!-- Badge de paso con alto contraste garantizado -->
                    <span class="badge px-3 py-2 rounded-pill fw-bold shadow-sm" style="background: rgba(0, 255, 204, 0.2); color: #00ffcc; border: 1px solid #00ffcc;">
                        ⚡ Paso 1 de 2
                    </span>
                </div>

                <div class="currency-selector d-flex justify-content-between align-items-center mb-4">
                    <span class="text-white fw-bold">Moneda de Pago</span>
                    <span class="text-success fw-bold">S/. Sol peruano (PEN)</span>
                </div>

                <?php if ($mensaje): ?>
                    <div class="alert alert-danger bg-danger bg-opacity-25 text-white border border-danger rounded-3 mb-3 small fw-bold">
                        <?= htmlspecialchars($mensaje) ?>
                    </div>
                <?php endif; ?>

                <form method="POST">
                    <?= csrf_campo() ?>
                    <div class="mb-4">
                        <label class="form-label label-high-contrast mb-2">SELECCIONA O ESCRIBE EL MONTO (S/)</label>
                        <input type="number" step="0.01" min="1" id="monto_input" name="monto" class="form-control form-control-casino fs-4 fw-bold text-center" placeholder="0.00" required>
                        
                        <div class="row g-2 mt-2">
                            <div class="col-3"><button type="button" class="btn chip-amount w-100" onclick="setMonto(10)">S/ 10</button></div>
                            <div class="col-3"><button type="button" class="btn chip-amount w-100" onclick="setMonto(20)">S/ 20</button></div>
                            <div class="col-3"><button type="button" class="btn chip-amount w-100" onclick="setMonto(50)">S/ 50</button></div>
                            <div class="col-3"><button type="button" class="btn chip-amount w-100" onclick="setMonto(100)">S/ 100</button></div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-deposit-main w-100">
                        GENERAR QR DE PAGO ➔
                    </button>
                </form>
            </div>

        </div>
    </div>

    <!-- Historial de Solicitudes -->
    <div class="row justify-content-center mt-4">
        <div class="col-lg-7 col-md-9">
            <div class="card history-card p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0 text-white">📜 Historial de Solicitudes</h6>
                    <small class="text-light opacity-75">Últimos movimientos</small>
                </div>
                
                <div class="table-responsive">
                    <table class="table table-dark table-hover align-middle mb-0" style="background: transparent;">
                        <thead class="text-info border-bottom border-secondary small fw-bold">
                            <tr>
                                <th>#</th>
                                <th>Monto</th>
                                <th>N° Operación</th>
                                <th class="text-end">Estado</th>
                            </tr>
                        </thead>
                        <tbody class="small text-white">
                            <?php
                            $stmt_historial = $pdo->prepare("SELECT id, monto, codigo_operacion, estado FROM recargas WHERE usuario_id = ? ORDER BY id DESC LIMIT 5");
                            $stmt_historial->execute([$usuario_id]);
                            $recargas = $stmt_historial->fetchAll();

                            if ($recargas):
                                foreach ($recargas as $rec):
                                    // Definir colores sólidos y texto legible para cada estado
                                    $badge_class = 'bg-warning text-dark'; // Pendiente por defecto
                                    $estado_texto = strtoupper($rec['estado']);
                                    
                                    if ($rec['estado'] === 'aprobado') {
                                        $badge_class = 'bg-success text-dark';
                                    } elseif ($rec['estado'] === 'rechazado') {
                                        $badge_class = 'bg-danger text-white';
                                    } elseif ($rec['estado'] === 'expirado') {
                                        $badge_class = 'bg-secondary text-white';
                                    }
                            ?>
                                    <tr>
                                        <td class="text-white">#<?= $rec['id'] ?></td>
                                        <td class="fw-bold text-success">S/ <?= number_format($rec['monto'], 2) ?></td>
                                        <td><code class="text-warning fw-bold"><?= htmlspecialchars($rec['codigo_operacion'] ?: 'Pendiente') ?></code></td>
                                        <td class="text-end">
                                            <span class="badge <?= $badge_class ?> px-3 py-1 text-uppercase fw-bold shadow-sm">
                                                <?= htmlspecialchars($estado_texto) ?>
                                            </span>
                                        </td>
                                    </tr>
                            <?php 
                                endforeach;
                            else:
                            ?>
                                <tr>
                                    <td colspan="4" class="text-center text-light opacity-75 py-3">No hay solicitudes registradas aún.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function setMonto(valor) {
    document.getElementById('monto_input').value = valor;
}
</script>

<?php require_once '../../includes/footer.php'; ?>