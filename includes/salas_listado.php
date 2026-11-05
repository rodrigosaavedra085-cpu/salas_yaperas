<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

// Obtener todas las salas activas (en espera o llenas)
$stmt_salas = $pdo->query("
    SELECT s.*, u.nickname AS creador 
    FROM salas s 
    JOIN usuarios u ON s.creador_id = u.id 
    WHERE s.estado IN ('esperando', 'llena', 'en_juego') 
    ORDER BY s.id DESC
");
$salas_activas = $stmt_salas->fetchAll();
?>

<!-- Link a Bootstrap Icons -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<style>
    .sala-banner-marino {
        background: linear-gradient(145deg, #0b1726, #07121f);
        border: 1px solid #1e3a5f;
        border-radius: 10px;
        padding: 16px 20px;
        margin-bottom: 15px;
        transition: all 0.2s ease-in-out;
    }
    .sala-banner-marino:hover {
        border-color: #00d2ff;
        box-shadow: 0 4px 20px rgba(0, 210, 255, 0.15);
        transform: translateY(-2px);
    }
    .badge-modo {
        background-color: #122840;
        color: #00d2ff;
        border: 1px solid #1f4773;
        font-size: 0.75rem;
        padding: 4px 10px;
        border-radius: 6px;
        font-weight: 600;
    }
    .badge-estado-esperando {
        color: #22c55e;
        font-weight: 600;
        font-size: 0.85rem;
    }
    .texto-secundario-claro {
        color: #94a3b8 !important;
    }
    .texto-info-sala {
        color: #cbd5e1 !important;
    }
    .avatar-slot {
        width: 36px;
        height: 36px;
        border-radius: 6px;
        object-fit: cover;
        border: 1px solid #00d2ff;
    }
    .avatar-empty {
        width: 36px;
        height: 36px;
        border-radius: 6px;
        border: 2px dashed #23436d;
        background-color: #060d16;
    }
    .btn-entrar-marino {
        background-color: #0284c7;
        color: #ffffff !important;
        font-weight: bold;
        border-radius: 8px;
        padding: 8px 20px;
        border: none;
        transition: all 0.2s;
    }
    .btn-entrar-marino:hover {
        background-color: #00d2ff;
        color: #000000 !important;
        box-shadow: 0 0 12px rgba(0, 210, 255, 0.5);
    }
    .text-gold {
        color: #ffc107 !important;
    }
    .text-cyan {
        color: #00d2ff !important;
    }
</style>

<div class="salas-container my-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="text-white fw-bold mb-0">🎯 Salas de Apuestas Disponibles</h3>
        <a href="crear_sala.php" class="btn btn-warning fw-bold">+ Crear Nueva Sala</a>
    </div>

    <?php if (empty($salas_activas)): ?>
        <div class="alert alert-dark text-center texto-secundario-claro border-secondary py-4">
            No hay salas activas en este momento. ¡Sé el primero en crear una!
        </div>
    <?php else: ?>
        <?php foreach ($salas_activas as $sala): ?>
            <?php 
                $stmt_jugadores = $pdo->prepare("
                    SELECT u.id, u.nickname, u.avatar 
                    FROM sala_jugadores sj 
                    JOIN usuarios u ON sj.usuario_id = u.id 
                    WHERE sj.sala_id = ?
                ");
                $stmt_jugadores->execute([$sala['id']]);
                $jugadores = $stmt_jugadores->fetchAll();

                $total_conectados = count($jugadores);
                $max_jugadores = 10;
                $slots_faltantes = $max_jugadores - $total_conectados;

                // CÁLCULO DE GANANCIA POR JUGADOR (Entrada - 1 PEN comisión) * 2
                $comision_plataforma = 1.00;
                $monto_neto = max(0, $sala['monto_apuesta'] - $comision_plataforma);
                $ganancia_estimada = $monto_neto * 2;
            ?>

            <div class="sala-banner-marino d-flex flex-wrap align-items-center justify-content-between gap-3">
                
                <!-- Bloque Izquierdo -->
                <div class="d-flex flex-column gap-1" style="min-width: 280px;">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="fs-5 fw-bold text-white">
                            <span class="text-danger fw-black">dota</span> #<?= $sala['id'] ?> - <?= htmlspecialchars($sala['titulo']) ?>
                        </span>
                        <span class="badge-modo">Normal</span>
                        <span class="badge-modo" style="color: #a855f7; border-color: #6b21a8;">Captains Mode</span>
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <span class="badge-estado-esperando">🟢 Esperando jugadores</span>
                        <span class="texto-secundario-claro">• Faltan <?= $slots_faltantes ?> jugadores</span>
                    </div>

                    <div class="texto-info-sala" style="font-size: 0.85rem;">
                        Creado por <span class="text-cyan fw-bold"><?= htmlspecialchars($sala['creador']) ?></span>
                    </div>

                    <div class="d-flex gap-4 mt-2">
                        <div>
                            <small class="texto-secundario-claro d-block" style="font-size: 0.75rem;">Entrada</small>
                            <span class="fw-bold text-white"><?= number_format($sala['monto_apuesta'], 2) ?> PEN</span>
                        </div>
                        <div>
                            <small class="texto-secundario-claro d-block" style="font-size: 0.75rem;">Ganancia Est.</small>
                            <span class="fw-bold text-gold"><?= number_format($ganancia_estimada, 2) ?> PEN</span>
                        </div>
                    </div>
                </div>

                <!-- Bloque Derecho -->
                <div class="d-flex align-items-center gap-3 flex-wrap">
                    <div class="d-flex align-items-center gap-1">
                        <?php foreach ($jugadores as $j): ?>
                            <img src="<?= htmlspecialchars($j['avatar'] ?: '../assets/images/default_avatar.jpg') ?>" 
                                 class="avatar-slot" 
                                 title="<?= htmlspecialchars($j['nickname']) ?>">
                        <?php endforeach; ?>

                        <?php for ($i = 0; $i < $slots_faltantes; $i++): ?>
                            <div class="avatar-empty"></div>
                        <?php endfor; ?>
                    </div>

                    <div class="d-flex align-items-center gap-3 ms-md-2">
                        <span class="fw-bold text-white fs-6">
                            <i class="bi bi-people-fill texto-secundario-claro me-1"></i><?= $total_conectados ?>/<?= $max_jugadores ?>
                        </span>

                        <!-- Formulario para unirse directamente descontando el saldo al hacer clic -->
                        <form action="../salas/unirse_equipo.php" method="POST" class="d-inline">
                            <input type="hidden" name="sala_id" value="<?= $sala['id'] ?>">
                            <button type="submit" class="btn btn-entrar-marino d-inline-flex align-items-center gap-1">
                                Entrar <i class="bi bi-chevron-right"></i>
                            </button>
                        </form>
                    </div>
                </div>

            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
