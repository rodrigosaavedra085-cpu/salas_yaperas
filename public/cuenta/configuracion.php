<?php
// public/cuenta/configuracion.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

requiere_login();

$u = usuario_actual($pdo);
if (!$u) {
    header('Location: ' . BASE_URL . '/auth/logout.php');
    exit;
}
$uid = (int) $u['id'];

$roles_validos = ['Carry', 'Mid', 'Off', 'Pos 4', 'Pos 5'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valido()) {
        set_flash('error', 'Sesión expirada. Inténtalo de nuevo.');
        header('Location: ' . BASE_URL . '/cuenta/configuracion.php');
        exit;
    }

    $accion = $_POST['accion'] ?? '';

    // --- Datos de juego ---
    if ($accion === 'juego') {
        $roles       = array_values(array_intersect($roles_validos, (array) ($_POST['roles'] ?? [])));
        $mmr_core    = (int) ($_POST['mmr_core'] ?? 0);
        $mmr_support = (int) ($_POST['mmr_support'] ?? 0);

        if (count($roles) < 1 || count($roles) > 3) {
            set_flash('error', 'Selecciona entre 1 y 3 roles.');
        } elseif ($mmr_core < 0 || $mmr_core > 15000 || $mmr_support < 0 || $mmr_support > 15000) {
            set_flash('error', 'El MMR debe estar entre 0 y 15000.');
        } else {
            $pdo->prepare('UPDATE usuarios SET rol_principal = ?, mmr_core = ?, mmr_support = ? WHERE id = ?')
                ->execute([implode(', ', $roles), $mmr_core, $mmr_support, $uid]);
            set_flash('ok', 'Datos de juego actualizados.');
        }
    }

    // --- Cambiar contraseña ---
    if ($accion === 'password') {
        $actual    = $_POST['password_actual'] ?? '';
        $nueva     = $_POST['password_nueva'] ?? '';
        $confirmar = $_POST['password_confirmar'] ?? '';

        if (!password_verify($actual, $u['password'])) {
            set_flash('error', 'La contraseña actual no es correcta.');
        } elseif (strlen($nueva) < 8) {
            set_flash('error', 'La nueva contraseña debe tener al menos 8 caracteres.');
        } elseif ($nueva !== $confirmar) {
            set_flash('error', 'Las contraseñas nuevas no coinciden.');
        } else {
            $pdo->prepare('UPDATE usuarios SET password = ? WHERE id = ?')
                ->execute([password_hash($nueva, PASSWORD_BCRYPT), $uid]);
            session_regenerate_id(true);
            set_flash('ok', 'Contraseña actualizada.');
        }
    }

    header('Location: ' . BASE_URL . '/cuenta/configuracion.php');
    exit;
}

$roles_actuales = array_filter(array_map('trim', explode(',', (string) ($u['rol_principal'] ?? ''))));
$iconos = ['Carry' => '⚔️', 'Mid' => '⚡', 'Off' => '🛡️', 'Pos 4' => '🔥', 'Pos 5' => '✨'];

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="yp-page">
    <?php mostrar_flash(); ?>

    <!-- Datos de la cuenta -->
    <div class="yp-card">
        <h3 class="mb-3"><i class="bi bi-person-badge"></i> Datos de la cuenta</h3>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label fw-bold text-white">Nickname</label>
                <input type="text" class="form-control input-marino" value="<?= h($u['nickname']) ?>" readonly>
                <small class="yp-muted">El nickname es único y no se puede cambiar.</small>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-bold text-white">Correo electrónico</label>
                <input type="email" class="form-control input-marino" value="<?= h($u['email']) ?>" readonly>
            </div>
        </div>
    </div>

    <!-- Datos de juego -->
    <div class="yp-card">
        <h3 class="mb-3"><i class="bi bi-controller"></i> Datos de juego</h3>
        <form method="POST">
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="juego">

            <label class="form-label fw-bold text-white">
                Roles <span class="text-cyan fs-6">(hasta 3)</span>
            </label>
            <div class="d-flex flex-wrap gap-2 mb-1">
                <?php foreach ($roles_validos as $i => $rol): ?>
                    <input type="checkbox" class="btn-check role-checkbox" name="roles[]"
                           value="<?= h($rol) ?>" id="rol_<?= $i ?>"
                           <?= in_array($rol, $roles_actuales, true) ? 'checked' : '' ?>>
                    <label class="btn btn-rol-marino btn-sm px-3" for="rol_<?= $i ?>">
                        <?= $iconos[$rol] ?> <?= h($rol) ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <small id="role-warning" class="text-gold fw-bold d-block mb-3"></small>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label fw-bold text-white">⚔️ MMR Core</label>
                    <input type="number" name="mmr_core" min="0" max="15000"
                           class="form-control input-marino" value="<?= (int) $u['mmr_core'] ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-bold text-white">🛡️ MMR Support</label>
                    <input type="number" name="mmr_support" min="0" max="15000"
                           class="form-control input-marino" value="<?= (int) $u['mmr_support'] ?>">
                </div>
            </div>

            <button type="submit" class="yp-btn">Guardar cambios</button>
        </form>
    </div>

    <!-- Contraseña -->
    <div class="yp-card">
        <h3 class="mb-3"><i class="bi bi-shield-lock"></i> Cambiar contraseña</h3>
        <form method="POST" autocomplete="off">
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="password">

            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <label class="form-label fw-bold text-white">Contraseña actual</label>
                    <input type="password" name="password_actual" class="form-control input-marino" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-bold text-white">Nueva contraseña</label>
                    <input type="password" name="password_nueva" minlength="8" class="form-control input-marino" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-bold text-white">Confirmar nueva</label>
                    <input type="password" name="password_confirmar" minlength="8" class="form-control input-marino" required>
                </div>
            </div>

            <button type="submit" class="yp-btn">Actualizar contraseña</button>
        </form>
    </div>
</div>

<script>
// Máximo 3 roles seleccionados
document.addEventListener('DOMContentLoaded', function () {
    var cajas = document.querySelectorAll('.role-checkbox');
    var aviso = document.getElementById('role-warning');

    function revisar() {
        var marcadas = document.querySelectorAll('.role-checkbox:checked').length;
        cajas.forEach(function (c) { if (!c.checked) c.disabled = marcadas >= 3; });
        aviso.textContent = marcadas >= 3 ? 'Has seleccionado el máximo de 3 roles.' : '';
    }
    cajas.forEach(function (c) { c.addEventListener('change', revisar); });
    revisar();
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
