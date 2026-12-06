<?php
// public/admin/index.php - Panel de control (admin y mod)
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

$staff    = requiere_staff($pdo);
$es_admin = ($staff['rol'] === 'admin');

$total_usuarios  = (int) $pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
$total_salas     = (int) $pdo->query("SELECT COUNT(*) FROM salas WHERE estado IN ('esperando','llena','draft','en_juego')")->fetchColumn();
$recargas_pend   = (int) $pdo->query("SELECT COUNT(*) FROM recargas WHERE estado = 'pendiente' AND codigo_operacion <> '' AND voucher_imagen <> ''")->fetchColumn();
$retiros_pend    = (int) $pdo->query("SELECT COUNT(*) FROM retiros WHERE estado = 'pendiente'")->fetchColumn();

$com_total = $com_hoy = 0.0;
$ultimas_com = [];
$tabla_comisiones_ok = true;
if ($es_admin) {
    try {
        $com_total = (float) $pdo->query('SELECT COALESCE(SUM(monto),0) FROM comisiones')->fetchColumn();
        $com_hoy   = (float) $pdo->query('SELECT COALESCE(SUM(monto),0) FROM comisiones WHERE DATE(created_at) = CURDATE()')->fetchColumn();
        $ultimas_com = $pdo->query('SELECT c.sala_id, c.titulares, c.monto, c.pozo_bono, c.created_at, s.titulo
                                    FROM comisiones c LEFT JOIN salas s ON s.id = c.sala_id
                                    ORDER BY c.id DESC LIMIT 10')->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $tabla_comisiones_ok = false; // falta ejecutar migracion_comisiones.sql
    }
}

$salas = $pdo->query("
    SELECT s.*, u.nickname AS creador,
           (SELECT COUNT(*) FROM sala_jugadores sj WHERE sj.sala_id = s.id AND sj.tipo_slot = 'titular') AS titulares
    FROM salas s
    JOIN usuarios u ON s.creador_id = u.id
    WHERE s.estado IN ('esperando', 'llena', 'draft', 'en_juego')
    ORDER BY s.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="yp-page" style="max-width:1100px;">
    <?php mostrar_flash(); ?>
    <?php if (!empty($_GET['msg'])): ?>
        <div class="alert alert-info"><?= h($_GET['msg']) ?></div>
    <?php endif; ?>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <h2 class="text-cyan fw-bold mb-0">👑 Panel <?= $es_admin ? 'del administrador' : 'de moderación' ?></h2>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= BASE_URL ?>/admin/usuarios.php" class="yp-btn">👥 Usuarios</a>
            <a href="<?= BASE_URL ?>/admin/aprobar_recargas.php" class="yp-btn">
                💳 Recargas <?php if ($recargas_pend): ?><span class="badge bg-danger"><?= $recargas_pend ?></span><?php endif; ?>
            </a>
            <?php if ($es_admin): ?>
                <a href="<?= BASE_URL ?>/admin/aprobar_retiros.php" class="yp-btn">
                    🏦 Retiros <?php if ($retiros_pend): ?><span class="badge bg-danger"><?= $retiros_pend ?></span><?php endif; ?>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-3"><div class="yp-stat"><small>Usuarios</small><strong><?= $total_usuarios ?></strong></div></div>
        <div class="col-md-3"><div class="yp-stat"><small>Salas activas</small><strong><?= $total_salas ?></strong></div></div>
        <div class="col-md-3"><div class="yp-stat"><small>Recargas por validar</small><strong class="text-gold"><?= $recargas_pend ?></strong></div></div>
        <?php if ($es_admin): ?>
            <div class="col-md-3"><div class="yp-stat"><small>Retiros por pagar</small><strong class="text-gold"><?= $retiros_pend ?></strong></div></div>
        <?php endif; ?>
    </div>

    <?php if ($es_admin): ?>
        <?php if (!$tabla_comisiones_ok): ?>
            <div class="alert alert-warning">Falta ejecutar <code>migracion_comisiones.sql</code> en phpMyAdmin para registrar las comisiones.</div>
        <?php else: ?>
            <div class="row g-3 mb-4">
                <div class="col-md-3"><div class="yp-stat"><small>Comisiones de hoy</small><strong class="text-success">S/ <?= number_format($com_hoy, 2) ?></strong></div></div>
                <div class="col-md-3"><div class="yp-stat"><small>Comisiones totales</small><strong class="text-success">S/ <?= number_format($com_total, 2) ?></strong></div></div>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <p class="yp-muted small mb-3">
        Comisión de la plataforma: S/ <?= number_format(comision_por_jugador(), 2) ?> por jugador titular (salas "Con comisión" y "Con bono").
        Las salas "Sin comisión" reparten todo el pozo y las "Amistoso" no mueven dinero.
        En salas con bono el resultado de la plataforma = comisión − bono (puede ser negativo).
    </p>

    <div class="yp-card">
        <h3 class="mb-3">🎮 Salas activas</h3>
        <div class="table-responsive">
            <table class="table table-dark table-borderless align-middle mb-0">
                <thead>
                    <tr class="yp-muted small">
                        <th>ID</th><th>Título</th><th>Creador</th><th>Apuesta</th><th>Premio c/u (5v5)</th><th>Titulares</th><th>Estado</th><th>Declarar ganador</th><th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$salas): ?>
                    <tr><td colspan="9" class="text-center py-4 yp-muted">No hay salas activas.</td></tr>
                <?php else: foreach ($salas as $s): ?>
                    <tr>
                        <td>#<?= (int) $s['id'] ?></td>
                        <td class="fw-bold"><?= h($s['titulo']) ?> <small class="yp-muted"><?= tipos_sala()[tipo_sala($s)]['icono'] ?></small></td>
                        <td><?= h($s['creador']) ?></td>
                        <td class="text-success"><?= sala_es_gratis($s) ? 'Gratis' : 'S/ ' . number_format((float) $s['monto_apuesta'], 2) ?></td>
                        <td class="text-warning"><?= sala_es_gratis($s) ? '—' : 'S/ ' . number_format(premio_estimado_sala($s), 2) ?></td>
                        <td><span class="badge bg-secondary"><?= (int) $s['titulares'] ?> / 10</span></td>
                        <td><?= h(ucfirst($s['estado'])) ?></td>
                        <td>
                            <?php if ($s['estado'] === 'en_juego'): ?>
                                <form action="<?= BASE_URL ?>/admin/finalizar_sala.php" method="POST" class="d-flex gap-2">
                                    <?= csrf_campo() ?>
                                    <input type="hidden" name="sala_id" value="<?= (int) $s['id'] ?>">
                                    <button type="submit" name="ganador" value="radiant" class="btn btn-sm btn-outline-success"
                                            onclick="return confirm('¿Confirmar a RADIANT como ganador y pagar los premios? No se puede deshacer.')">🟢 Radiant</button>
                                    <button type="submit" name="ganador" value="dire" class="btn btn-sm btn-outline-danger"
                                            onclick="return confirm('¿Confirmar a DIRE como ganador y pagar los premios? No se puede deshacer.')">🔴 Dire</button>
                                </form>
                            <?php else: ?>
                                <span class="yp-muted small"><?= $s['estado'] === 'draft' ? 'En draft de capitanes' : 'Aún no inicia' ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="d-flex flex-wrap gap-1">
                                <a href="<?= BASE_URL ?>/salas/ver.php?id=<?= (int) $s['id'] ?>" class="btn btn-sm btn-outline-info">Ver</a>
                                <?php if (in_array($s['estado'], ['draft', 'en_juego'], true)): ?>
                                    <form action="<?= BASE_URL ?>/admin/reiniciar_sala.php" method="POST" class="m-0">
                                        <?= csrf_campo() ?>
                                        <input type="hidden" name="sala_id" value="<?= (int) $s['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-warning"
                                                onclick="return confirm('¿Reiniciar la sala? Vuelve a «esperando» con los mismos jugadores, sin mover dinero.')">🔄 Reiniciar</button>
                                    </form>
                                <?php endif; ?>
                                <form action="<?= BASE_URL ?>/salas/eliminar_sala.php" method="POST" class="m-0">
                                    <?= csrf_campo() ?>
                                    <input type="hidden" name="sala_id" value="<?= (int) $s['id'] ?>">
                                    <input type="hidden" name="desde" value="admin">
                                    <button type="submit" class="btn btn-sm btn-outline-danger"
                                            onclick="return confirm('¿Eliminar la sala? Se cancela y se REEMBOLSA la entrada a todos los jugadores.')">🗑 Eliminar</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($es_admin && $tabla_comisiones_ok): ?>
        <div class="yp-card mt-4">
            <h3 class="mb-3">💰 Últimas comisiones</h3>
            <div class="table-responsive">
                <table class="table table-dark table-borderless align-middle mb-0">
                    <thead><tr class="yp-muted small"><th>Fecha</th><th>Sala</th><th>Titulares</th><th class="text-end">Bono usado en el pozo</th><th class="text-end">Comisión</th></tr></thead>
                    <tbody>
                    <?php if (!$ultimas_com): ?>
                        <tr><td colspan="5" class="text-center py-3 yp-muted">Aún no hay salas finalizadas.</td></tr>
                    <?php else: foreach ($ultimas_com as $c): ?>
                        <tr>
                            <td class="small"><?= h(date('d/m/Y H:i', strtotime($c['created_at']))) ?></td>
                            <td>#<?= (int) $c['sala_id'] ?> <?= h($c['titulo'] ?? '') ?></td>
                            <td><?= (int) $c['titulares'] ?></td>
                            <td class="text-end" style="color:#c4b5fd;">S/ <?= number_format((float) $c['pozo_bono'], 2) ?></td>
                            <td class="text-end text-success fw-bold">S/ <?= number_format((float) $c['monto'], 2) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
