<?php
// public/baneados.php
// Lista PÚBLICA de usuarios baneados (visible para todos, incluso sin iniciar sesión).
// Solo muestra baneos vigentes: nick, motivo, desde cuándo y hasta cuándo. No se muestran datos privados.
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';

$por_pag = 30;
$pagina  = max(1, (int) ($_GET['p'] ?? 1));
$baneados = [];
$total = 0;
$tabla_ok = true;

try {
    $total   = (int) $pdo->query('SELECT COUNT(*) FROM sanciones WHERE tipo = \'ban\' AND ' . SQL_SANCION_VIGENTE)->fetchColumn();
    $paginas = max(1, (int) ceil($total / $por_pag));
    $pagina  = min($pagina, $paginas);
    $offset  = ($pagina - 1) * $por_pag;

    $baneados = $pdo->query("
        SELECT u.nickname, u.avatar, s.motivo, s.creado_en, s.expira_en
        FROM sanciones s
        JOIN usuarios u ON u.id = s.usuario_id
        WHERE s.tipo = 'ban' AND s.activo = 1 AND (s.expira_en IS NULL OR s.expira_en > NOW())
        ORDER BY s.id DESC
        LIMIT {$por_pag} OFFSET {$offset}
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('baneados: ' . $e->getMessage());
    $tabla_ok = false;
    $paginas = 1;
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="yp-page" style="max-width:1000px;">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 class="text-cyan fw-bold mb-0">🚫 Usuarios baneados</h2>
        <div class="yp-stat" style="min-width:160px;"><small>Baneos vigentes</small><strong><?= $total ?></strong></div>
    </div>

    <div class="yp-card">
        <p class="yp-muted small">Estos jugadores no pueden usar La Pecera. Si crees que es un error, escribe al equipo en Discord.</p>

        <?php if (!$tabla_ok): ?>
            <p class="yp-muted mb-0">La lista no está disponible por ahora.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-dark table-borderless align-middle mb-0">
                    <thead><tr class="yp-muted small"><th>Jugador</th><th>Motivo</th><th>Desde</th><th>Hasta</th></tr></thead>
                    <tbody>
                    <?php if (!$baneados): ?>
                        <tr><td colspan="4" class="text-center py-4 yp-muted">No hay usuarios baneados. 🎉</td></tr>
                    <?php else: foreach ($baneados as $b): ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="user-avatar-placeholder" style="width:30px;height:30px;">
                                        <?php if (!empty($b['avatar'])): ?>
                                            <img src="<?= h($b['avatar']) ?>" alt="">
                                        <?php else: ?>
                                            <?= h(strtoupper(mb_substr($b['nickname'], 0, 1))) ?>
                                        <?php endif; ?>
                                    </div>
                                    <span class="fw-bold"><?= h($b['nickname']) ?></span>
                                </div>
                            </td>
                            <td class="small"><?= h($b['motivo']) ?></td>
                            <td class="small"><?= h(date('d/m/Y', strtotime($b['creado_en']))) ?></td>
                            <td class="small">
                                <?php if (empty($b['expira_en'])): ?>
                                    <span class="badge bg-danger">PERMANENTE</span>
                                <?php else: ?>
                                    <?= h(date('d/m/Y H:i', strtotime($b['expira_en']))) ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($paginas > 1): ?>
                <nav class="d-flex justify-content-between align-items-center mt-3">
                    <a class="btn btn-sm btn-outline-info <?= $pagina <= 1 ? 'disabled' : '' ?>" href="?p=<?= $pagina - 1 ?>">← Anterior</a>
                    <span class="yp-muted small">Página <?= $pagina ?> de <?= $paginas ?></span>
                    <a class="btn btn-sm btn-outline-info <?= $pagina >= $paginas ? 'disabled' : '' ?>" href="?p=<?= $pagina + 1 ?>">Siguiente →</a>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
