<?php
// public/admin/usuario.php
// Ficha de un usuario: datos, sanciones, saldo/bono, rol, movimientos y bitácora.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

$staff    = requiere_staff($pdo);
$es_admin = ($staff['rol'] === 'admin');

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM usuarios WHERE id = ?');
$stmt->execute([$id]);
$u = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$u) {
    set_flash('error', 'El usuario no existe.');
    redirigir('/admin/usuarios.php');
}

$es_yo        = ((int) $u['id'] === (int) $staff['id']);
$puede_sancionar = !$es_yo && rango_rol($staff['rol']) > rango_rol($u['rol']);

$ban      = sancion_vigente($pdo, $id, 'ban');
$silencio = sancion_vigente($pdo, $id, 'silencio');

$stmt = $pdo->prepare('SELECT s.*, a.nickname AS por, l.nickname AS levanto
                       FROM sanciones s
                       LEFT JOIN usuarios a ON a.id = s.creado_por
                       LEFT JOIN usuarios l ON l.id = s.levantado_por
                       WHERE s.usuario_id = ? ORDER BY s.id DESC LIMIT 15');
$stmt->execute([$id]);
$historial = $stmt->fetchAll(PDO::FETCH_ASSOC);

$movs = $log = [];
$auditoria = [];
if ($es_admin) {
    $stmt = $pdo->prepare('SELECT tipo, moneda, monto, saldo_anterior, saldo_resultante, descripcion, fecha
                           FROM movimientos WHERE usuario_id = ? ORDER BY id DESC LIMIT 15');
    $stmt->execute([$id]);
    $movs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare('SELECT l.*, a.nickname AS admin FROM admin_log l LEFT JOIN usuarios a ON a.id = l.admin_id
                           WHERE l.usuario_id = ? ORDER BY l.id DESC LIMIT 15');
    $stmt->execute([$id]);
    $log = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Auditoría: el saldo guardado debe coincidir con el "saldo final" del último movimiento de cada moneda
    foreach (['saldo' => 'Saldo normal', 'bono' => 'Saldo bono'] as $mon => $nombre) {
        $stmt = $pdo->prepare('SELECT saldo_resultante FROM movimientos WHERE usuario_id = ? AND moneda = ? ORDER BY id DESC LIMIT 1');
        $stmt->execute([$id, $mon]);
        $ultimo = $stmt->fetchColumn();
        $actual = round((float) ($mon === 'bono' ? $u['saldo_bono'] : $u['saldo']), 2);
        $auditoria[] = [
            'nombre' => $nombre,
            'actual' => $actual,
            'ultimo' => $ultimo === false ? null : round((float) $ultimo, 2),
            'ok'     => ($ultimo === false) ? ($actual == 0.0) : (round((float) $ultimo, 2) == $actual),
        ];
    }
}

$duraciones = duraciones_sancion();
$etiquetas_mov = ['recarga' => 'Recarga', 'apuesta' => 'Apuesta', 'premio' => 'Premio', 'retiro' => 'Retiro',
                  'reembolso' => 'Reembolso', 'ajuste' => 'Ajuste'];

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="yp-page" style="max-width:1100px;">
    <?php mostrar_flash(); ?>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 class="text-cyan fw-bold mb-0">
            👤 <?= h($u['nickname']) ?>
            <span class="badge bg-secondary fs-6"><?= h(strtoupper($u['rol'])) ?></span>
            <?php if ($ban): ?><span class="badge bg-danger fs-6">🚫 BANEADO</span><?php endif; ?>
            <?php if ($silencio): ?><span class="badge bg-warning text-dark fs-6">🔇 SILENCIADO</span><?php endif; ?>
        </h2>
        <a href="<?= BASE_URL ?>/admin/usuarios.php" class="yp-btn">← Usuarios</a>
    </div>

    <!-- Datos -->
    <div class="yp-card">
        <div class="row g-3">
            <div class="col-md-3"><div class="yp-stat"><small>ID</small><strong>#<?= (int) $u['id'] ?></strong></div></div>
            <div class="col-md-3"><div class="yp-stat"><small>Registro</small><strong class="fs-6"><?= h(date('d/m/Y', strtotime($u['created_at']))) ?></strong></div></div>
            <div class="col-md-3"><div class="yp-stat"><small>Steam ID</small><strong class="fs-6"><?= h($u['steam_id'] ?: '—') ?></strong></div></div>
            <div class="col-md-3"><div class="yp-stat"><small>Discord</small><strong class="fs-6"><?= h($u['discord_username'] ?: '—') ?></strong></div></div>
            <?php if ($es_admin): ?>
                <div class="col-md-3"><div class="yp-stat"><small>Correo</small><strong class="fs-6"><?= h($u['email']) ?></strong></div></div>
                <div class="col-md-3"><div class="yp-stat"><small>Saldo (retirable)</small><strong class="text-gold">S/ <?= number_format((float) $u['saldo'], 2) ?></strong></div></div>
                <div class="col-md-3"><div class="yp-stat"><small>Saldo bono (no retirable)</small><strong style="color:#c4b5fd;">S/ <?= number_format((float) $u['saldo_bono'], 2) ?></strong></div></div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Sanciones -->
    <div class="yp-card">
        <h3 class="mb-3">🛡️ Sanciones</h3>

        <?php if (!$puede_sancionar): ?>
            <p class="yp-muted mb-3">
                <?= $es_yo ? 'No puedes sancionarte a ti mismo.' : 'No tienes rango suficiente para sancionar a un ' . h($u['rol']) . '.' ?>
            </p>
        <?php endif; ?>

        <div class="row g-3">
            <?php foreach ([['ban', '🚫 Baneo', $ban, 'ban', 'unban', 'Banear', 'Levantar baneo'],
                            ['silencio', '🔇 Silencio (chat)', $silencio, 'silenciar', 'desilenciar', 'Silenciar', 'Levantar silencio']] as [$tipo, $titulo, $activa, $a_poner, $a_quitar, $btn_poner, $btn_quitar]): ?>
                <div class="col-md-6">
                    <div class="yp-stat">
                        <div class="fw-bold mb-2"><?= $titulo ?></div>
                        <?php if ($activa): ?>
                            <p class="small mb-1">Vigente <?= h(sancion_hasta_texto($activa)) ?>.</p>
                            <p class="small yp-muted mb-2">Motivo: <?= h($activa['motivo']) ?></p>
                            <?php if ($puede_sancionar): ?>
                                <form method="POST" action="<?= BASE_URL ?>/admin/usuario_accion.php" class="m-0">
                                    <?= csrf_campo() ?>
                                    <input type="hidden" name="usuario_id" value="<?= $id ?>">
                                    <button type="submit" name="accion" value="<?= $a_quitar ?>" class="btn btn-sm btn-success"
                                            onclick="return confirm('¿Levantar este <?= $tipo === 'ban' ? 'baneo' : 'silencio' ?>?')"><?= $btn_quitar ?></button>
                                </form>
                            <?php endif; ?>
                        <?php elseif ($puede_sancionar): ?>
                            <form method="POST" action="<?= BASE_URL ?>/admin/usuario_accion.php" class="m-0">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="usuario_id" value="<?= $id ?>">
                                <input type="text" name="motivo" maxlength="255" class="form-control input-marino mb-2" placeholder="Motivo (obligatorio)" required>
                                <div class="d-flex gap-2">
                                    <select name="duracion" class="form-select input-marino">
                                        <?php foreach ($duraciones as $etq => $min): ?>
                                            <option value="<?= h($etq) ?>"><?= h($etq) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" name="accion" value="<?= $a_poner ?>" class="btn btn-danger"
                                            onclick="return confirm('¿Confirmas: <?= $btn_poner ?> a <?= h(addslashes($u['nickname'])) ?>?')"><?= $btn_poner ?></button>
                                </div>
                            </form>
                            <?php if ($tipo === 'ban'): ?>
                                <p class="small yp-muted mt-2 mb-0">Al banear, sale de las salas que aún no empiezan y se le reembolsa. Aparecerá en la lista pública de baneados.</p>
                            <?php endif; ?>
                        <?php else: ?>
                            <p class="small yp-muted mb-0">Sin sanción vigente.</p>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($historial): ?>
            <h6 class="mt-4 yp-muted">Historial de sanciones</h6>
            <div class="table-responsive">
                <table class="table table-dark table-borderless table-sm align-middle mb-0">
                    <thead><tr class="yp-muted small"><th>Fecha</th><th>Tipo</th><th>Motivo</th><th>Por</th><th>Duración / estado</th></tr></thead>
                    <tbody>
                    <?php foreach ($historial as $s):
                        $vigente = ((int) $s['activo'] === 1) && (empty($s['expira_en']) || strtotime($s['expira_en']) > time());
                    ?>
                        <tr>
                            <td class="small"><?= h(date('d/m/Y H:i', strtotime($s['creado_en']))) ?></td>
                            <td><?= $s['tipo'] === 'ban' ? '🚫 Ban' : '🔇 Silencio' ?></td>
                            <td class="small"><?= h($s['motivo']) ?></td>
                            <td class="small"><?= h($s['por'] ?? '—') ?></td>
                            <td class="small">
                                <?php if ($vigente): ?>
                                    <span class="text-danger">Vigente · <?= h(sancion_hasta_texto($s)) ?></span>
                                <?php elseif ((int) $s['activo'] === 0): ?>
                                    Levantada<?= $s['levanto'] ? ' por ' . h($s['levanto']) : '' ?>
                                <?php else: ?>
                                    Venció el <?= h(date('d/m/Y H:i', strtotime($s['expira_en']))) ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($es_admin): ?>
        <!-- Saldo / bono -->
        <div class="yp-card">
            <h3 class="mb-3">💰 Dar o quitar saldo / bono</h3>
            <form method="POST" action="<?= BASE_URL ?>/admin/usuario_accion.php" class="row g-2 align-items-end">
                <?= csrf_campo() ?>
                <input type="hidden" name="usuario_id" value="<?= $id ?>">
                <input type="hidden" name="accion" value="saldo">
                <div class="col-md-2">
                    <label class="form-label small yp-muted mb-1">Moneda</label>
                    <select name="moneda" class="form-select input-marino">
                        <option value="saldo">Saldo normal</option>
                        <option value="bono">🎁 Saldo bono</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small yp-muted mb-1">Operación</label>
                    <select name="operacion" class="form-select input-marino">
                        <option value="dar">➕ Dar</option>
                        <option value="quitar">➖ Quitar</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small yp-muted mb-1">Monto (S/)</label>
                    <input type="number" name="monto" step="0.01" min="0.01" max="5000" class="form-control input-marino" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small yp-muted mb-1">Motivo (lo ve el usuario)</label>
                    <input type="text" name="motivo" maxlength="150" class="form-control input-marino" required>
                </div>
                <div class="col-md-2 d-grid">
                    <button type="submit" class="yp-btn" onclick="return confirm('¿Aplicar este ajuste de saldo? Queda registrado en el historial del usuario.')">Aplicar</button>
                </div>
            </form>
            <p class="small yp-muted mt-2 mb-0">
                El <strong>saldo bono</strong> solo sirve para entrar a salas y no se puede retirar. Si el usuario gana una sala, el premio llega como saldo normal.
            </p>
        </div>

        <!-- Rol -->
        <div class="yp-card">
            <h3 class="mb-3">🎖️ Rol</h3>
            <?php if ($es_yo || $u['rol'] === 'admin'): ?>
                <p class="yp-muted mb-0">El rol de un administrador no se cambia desde el panel.</p>
            <?php else: ?>
                <form method="POST" action="<?= BASE_URL ?>/admin/usuario_accion.php" class="d-flex flex-wrap gap-2 align-items-end">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="usuario_id" value="<?= $id ?>">
                    <input type="hidden" name="accion" value="rol">
                    <div>
                        <label class="form-label small yp-muted mb-1">Nuevo rol</label>
                        <select name="rol" class="form-select input-marino">
                            <?php foreach (['cliente', 'socio', 'mod'] as $r): ?>
                                <option value="<?= $r ?>" <?= $u['rol'] === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="yp-btn" onclick="return confirm('¿Cambiar el rol de este usuario? Un mod puede validar recargas, crear salas y declarar ganadores.')">Cambiar rol</button>
                </form>
            <?php endif; ?>
        </div>

        <!-- Auditoría + movimientos -->
        <div class="yp-card">
            <h3 class="mb-3">🔎 Auditoría de saldo</h3>
            <?php foreach ($auditoria as $a): ?>
                <p class="mb-1">
                    <?= $a['ok'] ? '✅' : '⚠️' ?> <strong><?= h($a['nombre']) ?></strong>:
                    guardado S/ <?= number_format($a['actual'], 2) ?>
                    <?php if ($a['ultimo'] === null): ?>
                        · sin movimientos
                    <?php else: ?>
                        · último movimiento S/ <?= number_format($a['ultimo'], 2) ?>
                    <?php endif; ?>
                    <?= $a['ok'] ? '' : '<span class="text-warning">(no coincide: hay movimientos sin registrar)</span>' ?>
                </p>
            <?php endforeach; ?>

            <h6 class="mt-4 yp-muted">Últimos movimientos</h6>
            <div class="table-responsive">
                <table class="table table-dark table-borderless table-sm align-middle mb-0">
                    <thead><tr class="yp-muted small"><th>Fecha</th><th>Tipo</th><th class="text-end">Monto</th><th class="text-end">Saldo final</th><th>Detalle</th></tr></thead>
                    <tbody>
                    <?php if (!$movs): ?>
                        <tr><td colspan="5" class="text-center yp-muted py-3">Sin movimientos.</td></tr>
                    <?php else: foreach ($movs as $m):
                        $delta = (float) $m['saldo_resultante'] - (float) $m['saldo_anterior'];
                    ?>
                        <tr>
                            <td class="small"><?= h(date('d/m/Y H:i', strtotime($m['fecha']))) ?></td>
                            <td>
                                <span class="badge bg-secondary"><?= h($etiquetas_mov[$m['tipo']] ?? $m['tipo']) ?></span>
                                <?php if ($m['moneda'] === 'bono'): ?><span class="badge" style="background:#7c3aed;">🎁</span><?php endif; ?>
                            </td>
                            <td class="text-end fw-bold <?= $delta >= 0 ? 'text-success' : 'text-danger' ?>"><?= $delta >= 0 ? '+' : '−' ?> S/ <?= number_format(abs($delta), 2) ?></td>
                            <td class="text-end">S/ <?= number_format((float) $m['saldo_resultante'], 2) ?></td>
                            <td class="small"><?= h($m['descripcion'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($log): ?>
            <div class="yp-card">
                <h3 class="mb-3">📋 Bitácora del panel</h3>
                <div class="table-responsive">
                    <table class="table table-dark table-borderless table-sm align-middle mb-0">
                        <thead><tr class="yp-muted small"><th>Fecha</th><th>Staff</th><th>Acción</th><th>Detalle</th></tr></thead>
                        <tbody>
                        <?php foreach ($log as $l): ?>
                            <tr>
                                <td class="small"><?= h(date('d/m/Y H:i', strtotime($l['creado_en']))) ?></td>
                                <td class="small"><?= h($l['admin'] ?? '#' . $l['admin_id']) ?></td>
                                <td><span class="badge bg-secondary"><?= h($l['accion']) ?></span></td>
                                <td class="small"><?= h($l['detalle']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
