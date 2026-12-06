<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';

$stmt_salas = $pdo->query("
    SELECT s.*, u.nickname AS creador 
    FROM salas s 
    JOIN usuarios u ON s.creador_id = u.id 
    WHERE s.estado IN ('esperando', 'llena', 'draft', 'en_juego') 
    ORDER BY s.id DESC
");
$salas_activas = $stmt_salas->fetchAll();
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<style>
    .sala-banner-marino {
        position: relative;
        max-width: 1140px;
        margin: 0 auto 18px auto;
        background: transparent;
        border: none;
        padding: 42px 68px 34px 72px;
        transition: transform 0.2s ease-in-out, filter 0.2s ease-in-out;
    }
    .sala-banner-marino:hover {
        transform: translateY(-2px);
        filter: drop-shadow(0 6px 18px rgba(0, 210, 255, 0.22));
    }
    .sala-banner-marino > *:not(.sala-marco-tiburon) {
        position: relative;
        z-index: 1;
    }
    .sala-marco-tiburon {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        pointer-events: none;
        z-index: 0;
        overflow: visible;
    }
    .sala-marco-tiburon .cuerpo-tiburon {
        fill: url(#grad-tiburon-card);
        stroke: #1e3a5f;
        stroke-width: 2;
        stroke-linejoin: round;
        transition: stroke 0.2s ease;
    }
    .sala-banner-marino:hover .sala-marco-tiburon .cuerpo-tiburon {
        stroke: #00d2ff;
    }
    .sala-marco-tiburon .branquia-tiburon {
        fill: none;
        stroke: rgba(0, 210, 255, 0.28);
        stroke-width: 2;
        stroke-linecap: round;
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
    @media (max-width: 768px) {
        .sala-banner-marino {
            padding: 36px 24px 28px 24px;
        }
    }
</style>

<div class="salas-container my-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="text-white fw-bold mb-0">🎯 Salas de Apuestas Disponibles</h3>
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
                $max_jugadores = juegos_config()[$sala['juego'] ?? 'dota2']['jugadores'] ?? 10;
                $slots_faltantes = max(0, $max_jugadores - $total_conectados);

                $tipo_s            = tipo_sala($sala);
                $es_gratis_s       = sala_es_gratis($sala);
                $ganancia_estimada = premio_estimado_sala($sala, (int) $max_jugadores);
                $info_tipo         = tipos_sala()[$tipo_s];
            ?>

            <div class="sala-banner-marino d-flex flex-wrap align-items-center justify-content-between gap-3">
                <svg class="sala-marco-tiburon" viewBox="0 0 1200 190" preserveAspectRatio="none" aria-hidden="true">
                    <defs>
                        <linearGradient id="grad-tiburon-card" x1="0%" y1="0%" x2="100%" y2="100%">
                            <stop offset="0%" stop-color="#0b1726" />
                            <stop offset="100%" stop-color="#07121f" />
                        </linearGradient>
                    </defs>
                    <path class="cuerpo-tiburon" d="
                        M 6,6
                        L 62,24
                        Q 90,36 135,36
                        L 572,36
                        L 600,4
                        L 628,36
                        L 1070,36
                        Q 1174,44 1194,96
                        Q 1190,101 1178,104
                        L 1148,112
                        L 1182,124
                        Q 1166,150 1070,156
                        L 628,156
                        L 600,184
                        L 572,156
                        L 135,156
                        Q 90,156 62,166
                        L 6,184
                        L 36,95
                        Z
                    " />
                    <path class="branquia-tiburon" d="M 1168,74 Q 1172,88 1168,100 M 1160,72 Q 1164,88 1160,102 M 1152,74 Q 1156,88 1152,100" />
                </svg>

                <div class="d-flex flex-column gap-1" style="min-width: 280px;">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="fs-5 fw-bold text-white">
                            <?php
                                $juegos_cfg   = juegos_config();
                                $juego_sala   = isset($juegos_cfg[$sala['juego'] ?? '']) ? $sala['juego'] : 'dota2';
                                $nombre_juego = $juegos_cfg[$juego_sala]['nombre'];
                            ?>
                            <img src="<?= h(juego_logo_url($juego_sala)) ?>" alt="<?= h($nombre_juego) ?>" title="<?= h($nombre_juego) ?>" style="height: 26px; width: auto; max-width: 60px; object-fit: contain; vertical-align: middle;"
                                 onerror="this.replaceWith(Object.assign(document.createElement('span'),{className:'text-danger fw-bold',textContent:this.alt}))"> #<?= $sala['id'] ?> - <?= htmlspecialchars($sala['titulo']) ?>
                        </span>
                        <?php
                            $color_tipo = ['normal' => ['#38bdf8', '#0c4a6e'], 'sin_comision' => ['#4ade80', '#14532d'],
                                           'bono' => ['#fbbf24', '#78350f'], 'amistoso' => ['#c4b5fd', '#4c1d95']][$tipo_s];
                        ?>
                        <span class="badge-modo" style="color: <?= $color_tipo[0] ?>; border-color: <?= $color_tipo[1] ?>;">
                            <?= $info_tipo['icono'] ?> <?= h($info_tipo['nombre']) ?><?= $tipo_s === 'bono' ? ' +S/ ' . number_format(bono_sala($sala), 2) : '' ?>
                        </span>
                        <?php if (($sala['juego'] ?? 'dota2') === 'dota2'): ?>
                            <span class="badge-modo" style="color: #a855f7; border-color: #6b21a8;">Captains Mode</span>
                        <?php endif; ?>
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <?php if ($sala['estado'] === 'draft'): ?>
                            <span class="badge-estado-esperando" style="color:#ffc107;border-color:#ffc107;">🎯 Draft de capitanes</span>
                        <?php elseif ($sala['estado'] === 'en_juego'): ?>
                            <span class="badge-estado-esperando" style="color:#ff6b6b;border-color:#ff6b6b;">🔴 En juego</span>
                        <?php else: ?>
                            <span class="badge-estado-esperando">🟢 Esperando jugadores</span>
                            <span class="texto-secundario-claro">• Faltan <?= $slots_faltantes ?> jugadores</span>
                        <?php endif; ?>
                    </div>

                    <div class="texto-info-sala" style="font-size: 0.85rem;">
                        Creado por <span class="text-cyan fw-bold"><?= htmlspecialchars($sala['creador']) ?></span>
                    </div>

                    <div class="d-flex gap-4 mt-2">
                        <div>
                            <small class="texto-secundario-claro d-block" style="font-size: 0.75rem;">Entrada</small>
                            <span class="fw-bold text-white"><?= $es_gratis_s ? 'GRATIS' : number_format($sala['monto_apuesta'], 2) . ' PEN' ?></span>
                        </div>
                        <div>
                            <small class="texto-secundario-claro d-block" style="font-size: 0.75rem;">Ganancia Est.</small>
                            <span class="fw-bold text-gold"><?= $es_gratis_s ? '—' : number_format($ganancia_estimada, 2) . ' PEN' ?></span>
                        </div>
                    </div>
                </div>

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

                        <form action="<?= BASE_URL ?>/salas/unirse_equipo.php" method="POST" class="d-inline">
                            <?= csrf_campo() ?>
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