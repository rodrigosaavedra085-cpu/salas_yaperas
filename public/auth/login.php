<?php
require_once '../../config/config.php';
require_once '../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!empty($email) && !empty($password)) {
        $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['usuario_id'] = $user['id'];
            $_SESSION['nickname'] = $user['nickname'];
            $_SESSION['rol'] = $user['rol'];

            header('Location: ' . BASE_URL . '/index.php');
            exit;
        } else {
            $error = "Correo o contraseña incorrectos.";
        }
    } else {
        $error = "Completa todos los campos.";
    }
}

require_once '../../includes/header.php';
?>

<div class="row justify-content-center my-5">
    <div class="col-md-5">
        <div class="card p-4 shadow bg-dark text-white border-secondary" style="border-radius: 12px;">
            <h3 class="text-warning mb-3 text-center fw-bold">🦈 Iniciar Sesión</h3>

            <?php if ($error): ?>
                <div class="alert alert-danger bg-danger text-white border-0"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <form method="POST">
                <div class="mb-3">
                    <label class="form-label fw-bold">Correo Electrónico</label>
                    <input type="email" name="email" class="form-control bg-secondary text-white border-0 py-2" required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-bold">Contraseña</label>
                    <input type="password" name="password" class="form-control bg-secondary text-white border-0 py-2" required>
                </div>
                <div class="mb-3 text-end">
                    <a href="recuperar.php" class="text-white text-decoration-none" style="font-size: 0.88rem;">
                        Olvidé mi contraseña
                    </a>
                </div>
                <button type="submit" class="btn btn-warning w-100 fw-bold py-2 text-dark">Ingresar</button>
            </form>
            <div class="text-center mt-3">
                <small class="text-white">¿No tienes cuenta? <a href="register.php" class="text-warning text-decoration-none fw-bold">Regístrate aquí</a></small>
            </div>
        </div>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>