<?php
require_once '../../config/config.php';
require_once '../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $nickname = trim($_POST['nickname'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $roles_selected = $_POST['roles'] ?? [];
    $mmr_core = (int)($_POST['mmr_core'] ?? 0);
    $mmr_support = (int)($_POST['mmr_support'] ?? 0);
    $codigo_referido = trim($_POST['codigo_referido'] ?? '');

    if (count($roles_selected) < 1 || count($roles_selected) > 3) {
        $error = "Debes seleccionar como mínimo 1 y como máximo 3 roles.";
    } elseif (empty($email) || empty($nickname) || empty($password)) {
        $error = "Por favor completa todos los campos obligatorios.";
    } elseif ($password !== $confirm_password) {
        $error = "Las contraseñas no coinciden.";
    } else {
        $roles = implode(', ', $roles_selected);

        $stmt_check = $pdo->prepare("SELECT id FROM usuarios WHERE email = ? OR nickname = ?");
        $stmt_check->execute([$email, $nickname]);
        if ($stmt_check->fetch()) {
            $error = "El correo electrónico o el nickname ya están registrados.";
        } else {
            $password_hash = password_hash($password, PASSWORD_BCRYPT);
            
            $stmt_insert = $pdo->prepare("
                INSERT INTO usuarios (email, nickname, password, rol_principal, mmr_core, mmr_support, codigo_referido, saldo) 
                VALUES (?, ?, ?, ?, ?, ?, ?, 0.00)
            ");
            
            if ($stmt_insert->execute([$email, $nickname, $password_hash, $roles, $mmr_core, $mmr_support, $codigo_referido])) {
                header('Location: login.php?msg=' . urlencode('Cuenta creada con éxito. Inicia sesión.'));
                exit;
            } else {
                $error = "Hubo un error al registrar la cuenta. Inténtalo de nuevo.";
            }
        }
    }
}

require_once '../../includes/header.php';
?>

<!-- Estilos integrados para garantizar el tema marino Tiburoncín de alto contraste -->
<style>
    body {
        background-color: #060d16 !important;
        color: #ffffff !important;
    }
    .card-tiburoncin {
        background-color: #0b1726 !important;
        border: 1px solid #1e3a5f !important;
        border-radius: 12px;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.5);
    }
    .input-marino {
        background-color: #122136 !important;
        border: 1px solid #23436d !important;
        color: #ffffff !important;
        border-radius: 6px;
    }
    .input-marino:focus {
        border-color: #00d2ff !important;
        background-color: #152740 !important;
        color: #ffffff !important;
        box-shadow: 0 0 8px rgba(0, 210, 255, 0.4);
    }
    .input-marino::placeholder {
        color: #8da4c4 !important;
    }
    .text-cyan {
        color: #00d2ff !important;
    }
    .text-gold {
        color: #ffc107 !important;
    }
    .text-sub {
        color: #b0c4de !important;
    }
    .btn-rol-marino {
        background-color: #122136 !important;
        border: 1px solid #00a8e8 !important;
        color: #00d2ff !important;
        font-weight: 500;
    }
    .btn-check:checked + .btn-rol-marino {
        background-color: #00a8e8 !important;
        color: #000000 !important;
        font-weight: bold;
        box-shadow: 0 0 10px rgba(0, 210, 255, 0.6);
    }
    .btn-tiburoncin {
        background: linear-gradient(90deg, #ffc107, #ff9800) !important;
        color: #000000 !important;
        border: none !important;
        border-radius: 8px;
    }
    .btn-tiburoncin:hover {
        background: linear-gradient(90deg, #ffca28, #ffa726) !important;
    }
</style>

<div class="row justify-content-center my-4">
    <div class="col-md-8">
        <div class="card card-tiburoncin p-4">
            <h2 class="text-center text-cyan fw-bold mb-1">🦈 REGISTRO - SALAS YAPERAS</h2>
            <p class="text-center text-gold mb-4" style="font-size: 0.95rem;">¡Bienvenido al arrecife! Únete a la tribu de Tiburoncín.</p>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger bg-danger text-white border-0"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <form action="register.php" method="POST">
                <!-- Seccion Correo y Nickname -->
                <div class="row mb-3">
                    <div class="col-md-6 mb-3 mb-md-0">
                        <label class="form-label text-white fw-bold">Correo electrónico</label>
                        <input type="email" name="email" class="form-control input-marino py-2 mb-2" placeholder="tucorreo@dominio.com" required>
                        <small class="text-sub d-block" style="font-size: 0.82rem; line-height: 1.35;">
                            Te enviaremos un <span class="text-gold fw-bold">código de verificación</span> a este correo — es obligatorio para crear la cuenta. Úsalo también para <span class="text-gold fw-bold">recuperar tu contraseña</span> si la olvidas.
                        </small>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label text-white fw-bold">Nickname</label>
                        <input type="text" name="nickname" class="form-control input-marino py-2 mb-2" placeholder="Tu nick de Dota 2" required>
                        <small class="text-sub d-block" style="font-size: 0.82rem; line-height: 1.35;">
                            Tu nickname es <span class="text-gold fw-bold">único</span>: nadie más podrá usarlo y no se puede cambiar después (salvo pagando el cambio de nick). Elígelo bien.
                        </small>
                    </div>
                </div>

                <div class="row mb-3">
                    <div class="col-md-6 mb-3 mb-md-0">
                        <label class="form-label text-white fw-bold">Contraseña</label>
                        <input type="password" name="password" class="form-control input-marino py-2" placeholder="********" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label text-white fw-bold">Confirma tu contraseña</label>
                        <input type="password" name="confirm_password" class="form-control input-marino py-2" placeholder="********" required>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label fw-bold text-cyan">¿Cuál es tu juego principal?</label>
                    <div class="p-3 rounded border border-info" style="background-color: #07121f;">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="juego" checked id="dota2">
                            <label class="form-check-label text-white fw-bold" for="dota2">
                                🎮 Dota 2 <span class="text-cyan fw-normal">(Roles + MMR)</span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label fw-bold text-white">Preferencias iniciales de rol <span class="text-cyan fs-6">(Selecciona hasta 3 roles)</span></label>
                    <div class="d-flex flex-wrap gap-2 mb-1">
                        <input type="checkbox" class="btn-check role-checkbox" name="roles[]" value="Carry" id="role_carry">
                        <label class="btn btn-rol-marino btn-sm px-3" for="role_carry">⚔️ Carry</label>

                        <input type="checkbox" class="btn-check role-checkbox" name="roles[]" value="Mid" id="role_mid">
                        <label class="btn btn-rol-marino btn-sm px-3" for="role_mid">⚡ Mid</label>

                        <input type="checkbox" class="btn-check role-checkbox" name="roles[]" value="Off" id="role_off">
                        <label class="btn btn-rol-marino btn-sm px-3" for="role_off">🛡️ Off</label>

                        <input type="checkbox" class="btn-check role-checkbox" name="roles[]" value="Pos 4" id="role_pos4">
                        <label class="btn btn-rol-marino btn-sm px-3" for="role_pos4">🔥 Pos 4</label>

                        <input type="checkbox" class="btn-check role-checkbox" name="roles[]" value="Pos 5" id="role_pos5">
                        <label class="btn btn-rol-marino btn-sm px-3" for="role_pos5">✨ Pos 5</label>
                    </div>
                    <small id="role-warning" class="text-gold fw-bold d-block" style="font-size: 0.8rem;"></small>
                </div>

                <div class="row mb-3">
                    <div class="col-md-6 mb-3 mb-md-0">
                        <label class="form-label text-white fw-bold">⚔️ MMR Core</label>
                        <input type="number" name="mmr_core" class="form-control input-marino py-2" placeholder="Ej. 4500" value="0">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label text-white fw-bold">🛡️ MMR Support</label>
                        <input type="number" name="mmr_support" class="form-control input-marino py-2" placeholder="Ej. 4200" value="0">
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label text-white fw-bold">Código de referido (opcional)</label>
                    <input type="text" name="codigo_referido" class="form-control input-marino py-2" placeholder="Escribe el código (opcional)">
                </div>

                <div class="mb-4 form-check">
                    <input type="checkbox" class="form-check-input" id="terms" required>
                    <label class="form-check-label text-sub" for="terms" style="font-size: 0.85rem;">
                        Tengo 18 años de edad o más, he leído y aceptado los Términos y Condiciones y la Política de Privacidad.
                    </label>
                </div>

                <button type="submit" class="btn btn-tiburoncin w-100 fw-bold py-2 fs-5">CREAR CUENTA</button>
            </form>
            
            <div class="text-center mt-3">
                <small class="text-sub">¿Ya tienes una cuenta? <a href="login.php" class="text-cyan text-decoration-none fw-bold">Inicia sesión aquí</a></small>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const checkboxes = document.querySelectorAll('.role-checkbox');
    const warning = document.getElementById('role-warning');

    checkboxes.forEach(cb => {
        cb.addEventListener('change', function () {
            const checkedCount = document.querySelectorAll('.role-checkbox:checked').length;
            
            if (checkedCount >= 3) {
                checkboxes.forEach(box => {
                    if (!box.checked) box.disabled = true;
                });
                warning.textContent = "Has seleccionado el máximo de 3 roles permitidos.";
            } else {
                checkboxes.forEach(box => box.disabled = false);
                warning.textContent = "";
            }
        });
    });
});
</script>

<?php require_once '../../includes/footer.php'; ?>