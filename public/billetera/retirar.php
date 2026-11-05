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
        header('Location: /billetera/retirar.php');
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

            // Bloquear la fila del usuario para que no se pueda retirar dos veces a la vez
            $stmt = $pdo->prepare('SELECT saldo FROM usuarios WHERE id = ? FOR UPDATE');
            $stmt->execute([$uid]);
            $saldo = (float) $stmt->fetchColumn();

            if ($monto > $saldo) {
                $pdo->rollBack();
                set_flash('error', 'No tienes saldo suficiente para ese retiro.');
            } else {
                $nuevo = round($saldo - $monto, 2);

                $ok1 = $pdo->prepare('UPDATE usuarios SET saldo = ? WHERE id = ?')->execute([$nuevo, $uid]);
                $ok2 = $pdo->prepare('INSERT INTO retiros (usuario_id, monto, numero_yape) VALUES (?, ?, ?)')
                    ->execute([$uid, $monto, $yape]);
                $ok3 = $pdo->prepare(
                    "INSERT INTO movimientos (usuario_id, tipo, monto, saldo_anterior, saldo_resultante, descripcion)
                     VALUES (?, 'retiro', ?, ?, ?, ?)"
                )->execute([$uid, $monto, $saldo, $nuevo, 'Solicitud de retiro a Yape ' . $yape]);

                if (!$ok1 || !$ok2 || !$ok3) {
                    throw new RuntimeException('Falló alguna operación del retiro.');
                }

                $pdo->commit();
                set_flash('ok', 'Solicitud de retiro enviada. Será revisada por un administrador.');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', 'No se pudo registrar el retiro. Inténtalo de nuevo.');
        }
    }

    header('Location: /billetera/retirar.php');
    exit;
}

$u = usuario_actual($pdo);
if (!$u) {
    header('Location: /auth/logout.php');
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
