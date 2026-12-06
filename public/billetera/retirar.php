<?php
// public/billetera/retirar.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

requiere_login();

$uid = (int) $_SESSION['usuario_id'];

$MONTO_MINIMO = 10.00; // S/ mínimo por retiro

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valido()) {
        set_flash('error', 'Sesión expirada. Inténtalo de nuevo.');
        header('Location: ' . BASE_URL . '/billetera/retirar.php');
        exit;
    }

    $monto = round((float) str_replace(',', '.', $_POST['monto'] ?? '0'), 2);
    $yape  = preg_replace('/\D/', '', $_POST['numero_yape'] ?? '');

    if ($monto < $MONTO_MINIMO) {
        set_flash('error', 'El monto mínimo de retiro es S/ ' . number_format($MONTO_MINIMO, 2) . '.');
    } elseif (!preg_match('/^9\d{8}$/', $yape)) {
        set_flash('error', 'Ingresa un número de Yape válido (9 dígitos, empieza con 9).');
    } else {
        try {
            $pdo->beginTransaction();

            // ajustar_saldo bloquea la fila del usuario, descuenta SOLO el saldo normal (el bono no es
            // retirable) y deja el movimiento en el libro. Si no alcanza lanza "Saldo insuficiente."
            ajustar_saldo($pdo, $uid, -$monto, 'retiro', 'Solicitud de retiro a Yape ' . $yape, 'saldo');
            $pdo->prepare('INSERT INTO retiros (usuario_id, monto, numero_yape) VALUES (?, ?, ?)')
                ->execute([$uid, $monto, $yape]);

            $pdo->commit();
            set_flash('ok', 'Solicitud de retiro enviada. Será revisada por un administrador.');
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', $e->getMessage() === 'Saldo insuficiente.'
                ? 'No tienes saldo suficiente para ese retiro (el saldo bono no se puede retirar).'
                : 'No se pudo registrar el retiro.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('retirar: ' . $e->getMessage());
            set_flash('error', 'No se pudo registrar el retiro. Inténtalo de nuevo.');
        }
    }

    header('Location: ' . BASE_URL . '/billetera/retirar.php');
    exit;
}

$u = usuario_actual($pdo);
if (!$u) {
    header('Location: ' . BASE_URL . '/auth/logout.php');
    exit;
}

$stmt = $pdo->prepare('SELECT monto, numero_yape, estado, fecha FROM retiros WHERE usuario_id = ? ORDER BY id DESC LIMIT 10');
$stmt->execute([$uid]);
$retiros = $stmt->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="yp-page">
    <?php mostrar_flash(); ?>

    <div class="yp-card">
        <h2 class="mb-1"><i class="bi bi-bank"></i> Retirar saldo</h2>
        <p class="yp-muted mb-4">
            Saldo disponible: <strong class="text-gold">S/ <?= number_format((float) $u['saldo'], 2) ?></strong>
            · Mínimo por retiro: S/ <?= number_format($MONTO_MINIMO, 2) ?>
        </p>
        <?php if ((float) $u['saldo_bono'] > 0): ?>
            <p class="small mb-4" style="color:#c4b5fd;">
                🎁 Tienes S/ <?= number_format((float) $u['saldo_bono'], 2) ?> de saldo bono. No se puede retirar:
                úsalo para entrar a salas y, si ganas, el premio llega como saldo normal y ya podrás retirarlo.
            </p>
        <?php endif; ?>

        <form method="POST">
            <?= csrf_campo() ?>
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label fw-bold text-white">Monto (S/)</label>
                    <input type="number" name="monto" step="0.01" min="<?= $MONTO_MINIMO ?>"
                           max="<?= (float) $u['saldo'] ?>" class="form-control input-marino" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-bold text-white">Número de Yape</label>
                    <input type="text" name="numero_yape" inputmode="numeric" maxlength="9"
                           placeholder="9XXXXXXXX" class="form-control input-marino" required>
                </div>
            </div>
            <p class="yp-muted small">
                El monto se descuenta de tu saldo al enviar la solicitud. Si el retiro es rechazado, se te devuelve.
            </p>
            <button type="submit" class="yp-btn">Solicitar retiro</button>
        </form>
    </div>

    <div class="yp-card">
        <h3 class="mb-3">Mis últimos retiros</h3>
        <?php if (!$retiros): ?>
            <p class="yp-muted mb-0">Aún no has solicitado retiros.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-dark table-borderless align-middle mb-0">
                    <thead>
                        <tr class="yp-muted small">
                            <th>Fecha</th><th>Monto</th><th>Yape</th><th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($retiros as $r): ?>
                            <tr>
                                <td><?= h(date('d/m/Y H:i', strtotime($r['fecha']))) ?></td>
                                <td class="fw-bold">S/ <?= number_format((float) $r['monto'], 2) ?></td>
                                <td><?= h($r['numero_yape']) ?></td>
                                <td><span class="estado-pill <?= h($r['estado']) ?>"><?= h(strtoupper($r['estado'])) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
