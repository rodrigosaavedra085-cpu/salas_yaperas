<?php
// public/billetera/historial.php
// Historial de movimientos de saldo del usuario (recargas, apuestas, premios, retiros).
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

requiere_login();

$uid        = (int) $_SESSION['usuario_id'];
$por_pagina = 25;
$pagina     = max(1, (int) ($_GET['p'] ?? 1));

$stmt = $pdo->prepare('SELECT COUNT(*) FROM movimientos WHERE usuario_id = ?');
$stmt->execute([$uid]);
$total   = (int) $stmt->fetchColumn();
$paginas = max(1, (int) ceil($total / $por_pagina));
$pagina  = min($pagina, $paginas);
$offset  = ($pagina - 1) * $por_pagina;

// LIMIT/OFFSET van como enteros ya validados
$stmt = $pdo->prepare("
    SELECT tipo, moneda, monto, saldo_anterior, saldo_resultante, descripcion, fecha
    FROM movimientos
    WHERE usuario_id = ?
    ORDER BY id DESC
    LIMIT {$por_pagina} OFFSET {$offset}
");
$stmt->execute([$uid]);
$movimientos = $stmt->fetchAll(PDO::FETCH_ASSOC);

$etiquetas = [
    'recarga' => ['Recarga', 'success'],
    'apuesta' => ['Apuesta', 'warning'],
    'premio'  => ['Premio',  'info'],
    'retiro'  => ['Retiro',  'danger'],
    'reembolso' => ['Reembolso', 'secondary'],
    'ajuste'  => ['Ajuste',  'primary'],
];

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="yp-page" style="max-width:1100px;">
    <?php mostrar_flash(); ?>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <h2 class="text-cyan fw-bold mb-0">📜 Mi historial de movimientos</h2>
        <div class="yp-stat" style="min-width:200px;">
            <small>Saldo actual</small>
            <strong>S/ <?= number_format($saldo_usuario, 2) ?></strong>
        </div>
        <div class="yp-stat" style="min-width:200px;">
            <small>Saldo bono (no retirable)</small>
            <strong style="color:#c4b5fd;">S/ <?= number_format($saldo_bono_usuario, 2) ?></strong>
        </div>
    </div>

    <div class="yp-card">
        <div class="table-responsive">
            <table class="table table-dark table-borderless align-middle mb-0">
                <thead>
                    <tr class="yp-muted small">
                        <th>Fecha</th><th>Tipo</th><th class="text-end">Monto</th>
                        <th class="text-end">Saldo anterior</th><th class="text-end">Saldo final</th><th>Detalle</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$movimientos): ?>
                    <tr><td colspan="6" class="text-center py-4 yp-muted">Todavía no tienes movimientos.</td></tr>
                <?php else: foreach ($movimientos as $m):
                    $delta = (float) $m['saldo_resultante'] - (float) $m['saldo_anterior'];
                    [$texto, $color] = $etiquetas[$m['tipo']] ?? [ucfirst($m['tipo']), 'secondary'];
                ?>
                    <tr>
                        <td class="small"><?= h(date('d/m/Y H:i', strtotime($m['fecha']))) ?></td>
                        <td>
                            <span class="badge bg-<?= $color ?>"><?= h($texto) ?></span>
                            <?php if (($m['moneda'] ?? 'saldo') === 'bono'): ?><span class="badge" style="background:#7c3aed;">🎁 BONO</span><?php endif; ?>
                        </td>
                        <td class="text-end fw-bold <?= $delta >= 0 ? 'text-success' : 'text-danger' ?>">
                            <?= $delta >= 0 ? '+' : '−' ?> S/ <?= number_format(abs($delta), 2) ?>
                        </td>
                        <td class="text-end yp-muted">S/ <?= number_format((float) $m['saldo_anterior'], 2) ?></td>
                        <td class="text-end">S/ <?= number_format((float) $m['saldo_resultante'], 2) ?></td>
                        <td class="small"><?= h($m['descripcion'] ?? '') ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($paginas > 1): ?>
            <nav class="d-flex justify-content-between align-items-center mt-3">
                <a class="btn btn-sm btn-outline-info <?= $pagina <= 1 ? 'disabled' : '' ?>" href="?p=<?= $pagina - 1 ?>">← Más recientes</a>
                <span class="yp-muted small">Página <?= $pagina ?> de <?= $paginas ?></span>
                <a class="btn btn-sm btn-outline-info <?= $pagina >= $paginas ? 'disabled' : '' ?>" href="?p=<?= $pagina + 1 ?>">Más antiguos →</a>
            </nav>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
