<?php
// public/admin/usuarios.php
// Buscador de usuarios (admin y mod). Desde aquí se entra a la ficha de cada usuario
// para banear, silenciar, dar saldo/bono o cambiar su rol.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

$staff    = requiere_staff($pdo);
$es_admin = ($staff['rol'] === 'admin');

$q       = trim((string) ($_GET['q'] ?? ''));
$rol_f   = (string) ($_GET['rol'] ?? '');
$estado  = (string) ($_GET['estado'] ?? '');
$pagina  = max(1, (int) ($_GET['p'] ?? 1));
$por_pag = 25;

$ban_sql = "EXISTS (SELECT 1 FROM sanciones sb WHERE sb.usuario_id = u.id AND sb.tipo = 'ban' AND sb.activo = 1
            AND (sb.expira_en IS NULL OR sb.expira_en > NOW()))";
$sil_sql = "EXISTS (SELECT 1 FROM sanciones ss WHERE ss.usuario_id = u.id AND ss.tipo = 'silencio' AND ss.activo = 1
            AND (ss.expira_en IS NULL OR ss.expira_en > NOW()))";

$where  = [];
$params = [];

if ($q !== '') {
    $like  = '%' . addcslashes($q, '%_\\') . '%';
    $conds = ['u.nickname LIKE ?', 'u.discord_username LIKE ?', 'u.steam_id = ?', 'u.discord_id = ?'];
    $par   = [$like, $like, $q, $q];
    if ($es_admin) {                       // el correo solo lo ve el admin
        $conds[] = 'u.email LIKE ?';
        $par[]   = $like;
    }
    if (ctype_digit($q)) {
        array_unshift($conds, 'u.id = ?');
        array_unshift($par, (int) $q);
    }
    $where[]  = '(' . implode(' OR ', $conds) . ')';
    $params   = array_merge($params, $par);
}
if (in_array($rol_f, ['cliente', 'socio', 'mod', 'admin'], true)) {
    $where[]  = 'u.rol = ?';
    $params[] = $rol_f;
}
if ($estado === 'baneados') {
    $where[] = $ban_sql;
} elseif ($estado === 'silenciados') {
    $where[] = $sil_sql;
}
$donde = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("SELECT COUNT(*) FROM usuarios u {$donde}");
$stmt->execute($params);
$total   = (int) $stmt->fetchColumn();
$paginas = max(1, (int) ceil($total / $por_pag));
$pagina  = min($pagina, $paginas);
$offset  = ($pagina - 1) * $por_pag;

$stmt = $pdo->prepare("
    SELECT u.id, u.nickname, u.email, u.rol, u.saldo, u.saldo_bono, u.avatar, u.created_at,
           {$ban_sql} AS baneado, {$sil_sql} AS silenciado
    FROM usuarios u
    {$donde}
    ORDER BY u.id DESC
    LIMIT {$por_pag} OFFSET {$offset}
");
$stmt->execute($params);
$usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);

$qs = function (int $p) use ($q, $rol_f, $estado): string {
    return '?' . http_build_query(['q' => $q, 'rol' => $rol_f, 'estado' => $estado, 'p' => $p]);
};

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="yp-page" style="max-width:1100px;">
    <?php mostrar_flash(); ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="text-cyan fw-bold mb-0">👥 Usuarios</h2>
        <a href="<?= BASE_URL ?>/admin/index.php" class="yp-btn">← Panel</a>
    </div>

    <div class="yp-card">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label small yp-muted mb-1">Buscar</label>
                <input type="text" name="q" value="<?= h($q) ?>" class="form-control input-marino"
                       placeholder="Nick, ID, Steam ID, Discord<?= $es_admin ? ', correo' : '' ?>…" autofocus>
            </div>
            <div class="col-md-2">
                <label class="form-label small yp-muted mb-1">Rol</label>
                <select name="rol" class="form-select input-marino">
                    <option value="">Todos</option>
                    <?php foreach (['cliente', 'socio', 'mod', 'admin'] as $r): ?>
                        <option value="<?= $r ?>" <?= $rol_f === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small yp-muted mb-1">Estado</label>
                <select name="estado" class="form-select input-marino">
                    <option value="">Todos</option>
                    <option value="baneados" <?= $estado === 'baneados' ? 'selected' : '' ?>>🚫 Baneados</option>
                    <option value="silenciados" <?= $estado === 'silenciados' ? 'selected' : '' ?>>🔇 Silenciados</option>
                </select>
            </div>
            <div class="col-md-2 d-grid">
                <button type="submit" class="yp-btn">Buscar</button>
            </div>
        </form>
    </div>

    <div class="yp-card">
        <p class="yp-muted small"><?= $total ?> usuario(s) encontrado(s).</p>
        <div class="table-responsive">
            <table class="table table-dark table-borderless align-middle mb-0">
                <thead>
                    <tr class="yp-muted small">
                        <th>ID</th><th>Usuario</th><th>Rol</th>
                        <?php if ($es_admin): ?><th class="text-end">Saldo</th><th class="text-end">Bono</th><?php endif; ?>
                        <th>Estado</th><th></th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$usuarios): ?>
                    <tr><td colspan="7" class="text-center py-4 yp-muted">No se encontraron usuarios.</td></tr>
                <?php else: foreach ($usuarios as $u): ?>
                    <tr>
                        <td class="yp-muted">#<?= (int) $u['id'] ?></td>
                        <td>
                            <div class="fw-bold"><?= h($u['nickname']) ?></div>
                            <?php if ($es_admin): ?><div class="yp-muted small"><?= h($u['email']) ?></div><?php endif; ?>
                        </td>
                        <td><span class="badge bg-secondary"><?= h(strtoupper($u['rol'])) ?></span></td>
                        <?php if ($es_admin): ?>
                            <td class="text-end text-gold">S/ <?= number_format((float) $u['saldo'], 2) ?></td>
                            <td class="text-end" style="color:#c4b5fd;">S/ <?= number_format((float) $u['saldo_bono'], 2) ?></td>
                        <?php endif; ?>
                        <td>
                            <?php if ($u['baneado']): ?><span class="badge bg-danger">🚫 BANEADO</span><?php endif; ?>
                            <?php if ($u['silenciado']): ?><span class="badge bg-warning text-dark">🔇 SILENCIADO</span><?php endif; ?>
                            <?php if (!$u['baneado'] && !$u['silenciado']): ?><span class="yp-muted small">—</span><?php endif; ?>
                        </td>
                        <td class="text-end">
                            <a href="<?= BASE_URL ?>/admin/usuario.php?id=<?= (int) $u['id'] ?>" class="btn btn-sm btn-outline-info">Gestionar</a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($paginas > 1): ?>
            <nav class="d-flex justify-content-between align-items-center mt-3">
                <a class="btn btn-sm btn-outline-info <?= $pagina <= 1 ? 'disabled' : '' ?>" href="<?= h($qs($pagina - 1)) ?>">← Anterior</a>
                <span class="yp-muted small">Página <?= $pagina ?> de <?= $paginas ?></span>
                <a class="btn btn-sm btn-outline-info <?= $pagina >= $paginas ? 'disabled' : '' ?>" href="<?= h($qs($pagina + 1)) ?>">Siguiente →</a>
            </nav>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
