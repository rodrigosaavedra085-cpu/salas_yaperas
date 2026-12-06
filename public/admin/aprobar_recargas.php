<?php
// public/admin/aprobar_recargas.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

requiere_staff($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_post_csrf('/admin/aprobar_recargas.php');

    $recarga_id = (int) ($_POST['recarga_id'] ?? 0);
    $accion     = $_POST['accion'] ?? '';

    try {
        $pdo->beginTransaction();

        // Solo recargas pendientes (así una recarga no se puede aprobar dos veces)
        $stmt = $pdo->prepare("SELECT * FROM recargas WHERE id = ? AND estado = 'pendiente' FOR UPDATE");
        $stmt->execute([$recarga_id]);
        $recarga = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$recarga) {
            throw new RuntimeException('La recarga no existe o ya fue procesada.');
        }

        if ($accion === 'aprobar') {
            if (empty($recarga['codigo_operacion']) || empty($recarga['voucher_imagen'])) {
                throw new RuntimeException('Esta recarga no tiene código de operación o voucher.');
            }
            $pdo->prepare("UPDATE recargas SET estado = 'aprobado' WHERE id = ?")->execute([$recarga_id]);
            ajustar_saldo($pdo, (int) $recarga['usuario_id'], (float) $recarga['monto'], 'recarga',
                'Recarga Yape aprobada #' . $recarga_id . ' (op. ' . $recarga['codigo_operacion'] . ')');
            $mensaje = 'Recarga de S/ ' . number_format((float) $recarga['monto'], 2) . ' aprobada.';
        } elseif ($accion === 'rechazar') {
            $pdo->prepare("UPDATE recargas SET estado = 'rechazado' WHERE id = ?")->execute([$recarga_id]);
            $mensaje = 'Recarga rechazada.';
        } else {
            throw new RuntimeException('Acción no válida.');
        }

        $pdo->commit();
        set_flash('ok', $mensaje);
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', $e->getMessage());
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', 'Error inesperado. No se cambió nada.');
    }
    redirigir('/admin/aprobar_recargas.php');
}

// Solo las que ya tienen comprobante: las demás son órdenes que el usuario no terminó de pagar
$recargas = $pdo->query("
    SELECT r.*, u.nickname
    FROM recargas r
    JOIN usuarios u ON r.usuario_id = u.id
    WHERE r.estado = 'pendiente' AND r.codigo_operacion <> '' AND r.voucher_imagen <> ''
    ORDER BY r.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="yp-page" style="max-width:1100px;">
    <?php mostrar_flash(); ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="text-cyan fw-bold mb-0">💳 Validar Yapes</h2>
        <a href="<?= BASE_URL ?>/admin/index.php" class="yp-btn">← Panel</a>
    </div>

    <div class="yp-card">
        <div class="table-responsive">
            <table class="table table-dark table-borderless align-middle mb-0">
                <thead>
                    <tr class="yp-muted small">
                        <th>Fecha</th><th>Usuario</th><th>Monto</th><th>Código</th><th>Voucher</th><th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$recargas): ?>
                    <tr><td colspan="6" class="text-center py-4 yp-muted">No hay recargas pendientes de verificación.</td></tr>
                <?php else: foreach ($recargas as $r): ?>
                    <tr>
                        <td><?= h($r['created_at']) ?></td>
                        <td class="fw-bold"><?= h($r['nickname']) ?></td>
                        <td class="text-success fw-bold">S/ <?= number_format((float) $r['monto'], 2) ?></td>
                        <td><span class="badge bg-secondary"><?= h($r['codigo_operacion']) ?></span></td>
                        <td>
                            <a href="<?= BASE_URL ?>/admin/voucher.php?f=<?= urlencode($r['voucher_imagen']) ?>" target="_blank" rel="noopener"
                               class="btn btn-sm btn-outline-info">🖼️ Ver</a>
                        </td>
                        <td>
                            <form method="POST" class="d-flex gap-2 m-0">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="recarga_id" value="<?= (int) $r['id'] ?>">
                                <button type="submit" name="accion" value="aprobar" class="btn btn-sm btn-success"
                                        onclick="return confirm('¿Confirmas que recibiste S/ <?= number_format((float) $r['monto'], 2) ?> en tu Yape?')">Aprobar</button>
                                <button type="submit" name="accion" value="rechazar" class="btn btn-sm btn-danger"
                                        onclick="return confirm('¿Rechazar esta recarga?')">Rechazar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
