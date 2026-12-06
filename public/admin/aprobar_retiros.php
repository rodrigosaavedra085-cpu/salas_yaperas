<?php
// public/admin/aprobar_retiros.php
// Los retiros ya descontaron el saldo al solicitarse. Aquí el admin:
//   - APRUEBA: después de enviar el Yape manualmente (solo cambia el estado)
//   - RECHAZA: se devuelve el dinero al usuario
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

$admin = requiere_admin($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_post_csrf('/admin/aprobar_retiros.php');

    $retiro_id = (int) ($_POST['retiro_id'] ?? 0);
    $accion    = $_POST['accion'] ?? '';

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT * FROM retiros WHERE id = ? AND estado = 'pendiente' FOR UPDATE");
        $stmt->execute([$retiro_id]);
        $retiro = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$retiro) {
            throw new RuntimeException('El retiro no existe o ya fue procesado.');
        }

        if ($accion === 'aprobar') {
            $pdo->prepare("UPDATE retiros SET estado = 'aprobado', admin_id = ? WHERE id = ?")
                ->execute([(int) $admin['id'], $retiro_id]);
            $mensaje = 'Retiro aprobado. Recuerda haber enviado S/ ' . number_format((float) $retiro['monto'], 2)
                . ' al Yape ' . $retiro['numero_yape'] . '.';
        } elseif ($accion === 'rechazar') {
            $pdo->prepare("UPDATE retiros SET estado = 'rechazado', admin_id = ? WHERE id = ?")
                ->execute([(int) $admin['id'], $retiro_id]);
            ajustar_saldo($pdo, (int) $retiro['usuario_id'], (float) $retiro['monto'], 'reembolso',
                'Reembolso de retiro rechazado #' . $retiro_id);
            $mensaje = 'Retiro rechazado y dinero devuelto al usuario.';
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
    redirigir('/admin/aprobar_retiros.php');
}

$retiros = $pdo->query("
    SELECT r.*, u.nickname
    FROM retiros r
    JOIN usuarios u ON r.usuario_id = u.id
    WHERE r.estado = 'pendiente'
    ORDER BY r.id ASC
")->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="yp-page" style="max-width:1100px;">
    <?php mostrar_flash(); ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="text-cyan fw-bold mb-0">🏦 Retiros pendientes</h2>
        <a href="<?= BASE_URL ?>/admin/index.php" class="yp-btn">← Panel</a>
    </div>

    <div class="yp-card">
        <p class="yp-muted small">Primero envía el Yape al número indicado y luego pulsa <strong>Aprobar</strong>. Si lo rechazas, el dinero vuelve al saldo del jugador.</p>
        <div class="table-responsive">
            <table class="table table-dark table-borderless align-middle mb-0">
                <thead>
                    <tr class="yp-muted small">
                        <th>Fecha</th><th>Usuario</th><th>Monto</th><th>Yape destino</th><th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$retiros): ?>
                    <tr><td colspan="5" class="text-center py-4 yp-muted">No hay retiros pendientes.</td></tr>
                <?php else: foreach ($retiros as $r): ?>
                    <tr>
                        <td><?= h($r['fecha']) ?></td>
                        <td class="fw-bold"><?= h($r['nickname']) ?></td>
                        <td class="text-gold fw-bold">S/ <?= number_format((float) $r['monto'], 2) ?></td>
                        <td><?= h($r['numero_yape']) ?></td>
                        <td>
                            <form method="POST" class="d-flex gap-2 m-0">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="retiro_id" value="<?= (int) $r['id'] ?>">
                                <button type="submit" name="accion" value="aprobar" class="btn btn-sm btn-success"
                                        onclick="return confirm('¿Ya enviaste S/ <?= number_format((float) $r['monto'], 2) ?> al Yape <?= h($r['numero_yape']) ?>?')">Aprobar</button>
                                <button type="submit" name="accion" value="rechazar" class="btn btn-sm btn-danger"
                                        onclick="return confirm('¿Rechazar y devolver el dinero al jugador?')">Rechazar</button>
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
