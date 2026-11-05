<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

if (!isset($_SESSION['usuario_id'])) {
    header('Location: /auth/login.php');
    exit;
}

$usuario_id = $_SESSION['usuario_id'];

// Obtener el saldo actual del usuario para validación
$stmt_saldo = $pdo->prepare("SELECT saldo FROM usuarios WHERE id = ?");
$stmt_saldo->execute([$usuario_id]);
$saldo_actual = floatval($stmt_saldo->fetchColumn() ?: 0);

$mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $titulo = trim($_POST['titulo'] ?? '');
    $monto_apuesta = trim($_POST['monto_apuesta'] ?? '');

    if (!empty($titulo) && is_numeric($monto_apuesta) && floatval($monto_apuesta) > 0) {
        $monto_val = floatval($monto_apuesta);

        if ($saldo_actual < $monto_val) {
            $mensaje = "No tienes saldo suficiente en tu billetera (Saldo actual: S/ " . number_format($saldo_actual, 2) . ").";
        } else {
            try {
                $pdo->beginTransaction();

                // 1. Descontar la apuesta del saldo
                $stmt_desc = $pdo->prepare("UPDATE usuarios SET saldo = saldo - ? WHERE id = ?");
                $stmt_desc->execute([$monto_val, $usuario_id]);

                // 2. Insertar sala con las columnas exactas de la BD
                $stmt = $pdo->prepare("
                    INSERT INTO salas (titulo, monto_apuesta, comision_porcentaje, estado, creador_id) 
                    VALUES (?, ?, 10.00, 'esperando', ?)
                ");
                $stmt->execute([$titulo, $monto_val, $usuario_id]);
                $nueva_sala_id = $pdo->lastInsertId();

                // 3. Inscribir al creador en sala_jugadores
                $stmt_unir = $pdo->prepare("INSERT INTO sala_jugadores (sala_id, usuario_id) VALUES (?, ?)");
                $stmt_unir->execute([$nueva_sala_id, $usuario_id]);

                // 4. Actualizar saldo en sesión
                $stmt_new_saldo = $pdo->prepare("SELECT saldo FROM usuarios WHERE id = ?");
                $stmt_new_saldo->execute([$usuario_id]);
                $_SESSION['saldo'] = $stmt_new_saldo->fetchColumn();

                $pdo->commit();
                
                header("Location: ver.php?id={$nueva_sala_id}&msg=Sala%20creada%20exitosamente");
                exit;

            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $mensaje = "Error al crear la sala: " . $e->getMessage();
            }
        }
    } else {
        $mensaje = "Ingresa un título válido y un monto de apuesta mayor a 0.";
    }
}

// Ahora cargamos el header visual DESPUÉS de procesar la lógica de redirección
require_once __DIR__ . '/../../includes/header.php';
?>

<style>
    .card-marino-panel {
        background: linear-gradient(145deg, #0b1726, #07121f);
        border: 1px solid #1e3a5f;
        border-radius: 12px;
        padding: 25px;
        margin-bottom: 20px;
    }
    .form-control, .form-select {
        background-color: #060d16 !important;
        border: 1px solid #1e3a5f !important;
        color: #ffffff !important;
        border-radius: 8px;
        padding: 10px 15px;
    }
    .form-control:focus, .form-select:focus {
        border-color: #00ffcc !important;
        box-shadow: 0 0 10px rgba(0, 255, 204, 0.2);
    }
    .form-label {
        font-weight: 600;
        color: #94a3b8;
        font-size: 0.9rem;
        margin-bottom: 6px;
    }
    .text-cyan { color: #00ffcc !important; }
    .text-gold { color: #ffc107 !important; }
    
    .format-card {
        background-color: #060d16;
        border: 1px solid #1e3a5f;
        border-radius: 8px;
        padding: 12px;
        transition: all 0.2s ease;
    }
    .format-card.selected {
        border-color: #00ffcc;
        background: rgba(0, 255, 204, 0.05);
        box-shadow: 0 0 15px rgba(0, 255, 204, 0.15);
    }
</style>

<div class="container my-4" style="max-width: 1000px;">
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="text-white fw-bold mb-1">🎮 Crear Nueva Sala</h2>
            <p class="text-muted mb-0" style="font-size: 0.9rem;">Configura tu lobby competitivo y reta a la comunidad en Dota 2.</p>
        </div>
        <div class="card-marino-panel py-2 px-3 mb-0">
            <span class="text-muted" style="font-size: 0.8rem;">Saldo Disponible:</span>
            <div class="text-cyan fw-bold fs-5">S/ <?= number_format($saldo_actual, 2) ?></div>
        </div>
    </div>

    <?php if ($mensaje): ?>
        <div class="alert alert-danger bg-dark border-danger text-danger mb-4"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="row">
            
            <!-- Columna Izquierda -->
            <div class="col-lg-6">
                <div class="card-marino-panel h-100">
                    <h5 class="text-white fw-bold mb-3 pb-2 border-bottom border-secondary border-opacity-25">⚙️ Configuración General</h5>

                    <div class="mb-3">
                        <label class="form-label">Nombre de la Sala</label>
                        <input type="text" name="titulo" class="form-control" placeholder="Ej: Sala Yapera Pro #1" required value="<?= htmlspecialchars($_POST['titulo'] ?? '') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Apuesta por Jugador (S/)</label>
                        <input type="number" step="0.50" min="1" name="monto_apuesta" id="monto_apuesta" class="form-control" placeholder="Ej: 10" required value="<?= htmlspecialchars($_POST['monto_apuesta'] ?? '') ?>">
                        <div class="form-text text-muted mt-1">Pozo estimado (10 jugadores): <span id="ganancia_est" class="text-gold fw-bold">S/ 0.00</span></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Contraseña (Opcional)</label>
                        <input type="password" class="form-control" placeholder="Dejar vacío si es pública">
                    </div>
                </div>
            </div>

            <!-- Columna Derecha -->
            <div class="col-lg-6">
                <div class="card-marino-panel h-100">
                    <h5 class="text-white fw-bold mb-3 pb-2 border-bottom border-secondary border-opacity-25">🎯 Formato y Servidor</h5>

                    <div class="mb-3">
                        <label class="form-label">Formato de Juego</label>
                        <div class="row g-2">
                            <div class="col-6">
                                <div class="format-card selected text-center">
                                    <div class="text-white fw-bold">🛡️ 5 vs 5</div>
                                    <small class="text-muted" style="font-size: 0.75rem;">10 Jugadores</small>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="format-card text-center opacity-50">
                                    <div class="text-white fw-bold">⚔️ 1 vs 1</div>
                                    <small class="text-muted" style="font-size: 0.75rem;">Próximamente</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Ubicación del Servidor</label>
                        <select class="form-select">
                            <option value="Perú">🇵🇪 Perú (Recomendado)</option>
                            <option value="Chile">🇨🇱 Chile</option>
                            <option value="Brasil">🇧🇷 Brasil</option>
                        </select>
                    </div>

                    <div class="mt-4 pt-3">
                        <button type="submit" class="btn btn-success fw-bold w-100 py-3 shadow" style="font-size: 1.05rem; background: linear-gradient(135deg, #00f2fe, #00ffcc); color: #000; border: none;">
                            🚀 Publicar Sala
                        </button>
                    </div>

                </div>
            </div>

        </div>
    </form>
</div>

<script>
    const inputApuesta = document.getElementById('monto_apuesta');
    const spanGanancia = document.getElementById('ganancia_est');

    inputApuesta.addEventListener('input', function() {
        let apuesta = parseFloat(this.value) || 0;
        let ganancia = apuesta * 10;
        spanGanancia.textContent = 'S/ ' + ganancia.toFixed(2);
    });
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>