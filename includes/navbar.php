<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$saldo_actual = 0.00;
$nickname = 'tiburoncin';
$mmr = '3750';

if (isset($_SESSION['usuario_id']) && isset($pdo)) {
    $stmt_user = $pdo->prepare("SELECT saldo, nickname FROM usuarios WHERE id = ?");
    $stmt_user->execute([$_SESSION['usuario_id']]);
    $user_data = $stmt_user->fetch();
    if ($user_data) {
        $saldo_actual = $user_data['saldo'];
        $nickname = !empty($user_data['nickname']) ? $user_data['nickname'] : $nickname;
    }
}
?>

<nav class="navbar navbar-expand-lg navbar-dark bg-black border-bottom border-secondary mb-4 px-3">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold text-success" href="<?= BASE_URL ?>/index.php">🦈 SALAS YAPERAS</a>
        
        <div class="d-flex align-items-center ms-auto">
            <?php if (isset($_SESSION['usuario_id'])): ?>
                <!-- Saldo actual visible -->
                <div class="me-3 d-none d-md-block">
                    <span class="badge bg-dark border border-success text-success p-2 fs-6">SALDO: S/ <?= number_format($saldo_actual, 2) ?></span>
                </div>
                <div class="me-3">
                    <a href="<?= BASE_URL ?>/billetera/recargar.php" class="btn btn-success btn-sm fw-bold">+ RECARGAR</a>
                </div>

                <!-- Menú Desplegable con Función Global Directa -->
                <div class="position-relative">
                    <button class="btn btn-dark d-flex align-items-center px-2 py-1 border border-secondary rounded-3 text-start" 
                            type="button" 
                            onclick="toggleMenu(event)"
                            style="background-color: #121212; cursor: pointer;">
                        <!-- Mini Avatar con la inicial -->
                        <span class="badge bg-danger rounded-circle me-2 d-flex align-items-center justify-content-center text-white fw-bold" style="width: 30px; height: 30px; font-size: 0.9rem;">
                            <?= strtoupper(substr($nickname, 0, 1)) ?>
                        </span>
                        <div class="d-flex flex-column me-1">
                            <span class="fw-bold text-light lh-1" style="font-size: 0.85rem;"><?= htmlspecialchars($nickname) ?></span>
                            <span class="text-muted lh-1 mt-1" style="font-size: 0.7rem;">MMR <strong class="text-info"><?= $mmr ?></strong></span>
                        </div>
                    </button>

                    <!-- Lista Desplegable -->
                    <ul id="globalDropdownMenu" class="dropdown-menu dropdown-menu-dark shadow-lg py-2 mt-2" style="display: none; position: absolute; right: 0; background-color: #161b22; border: 1px solid #30363d; min-width: 220px; z-index: 99999;">
                        <li><a class="dropdown-item py-2" href="<?= BASE_URL ?>/perfil.php">👤 Ver perfil</a></li>
                        <li><a class="dropdown-item py-2" href="<?= BASE_URL ?>/configuracion.php">⚙️ Configuración de la cuenta</a></li>
                        <li><hr class="dropdown-divider border-secondary"></li>
                        <li><a class="dropdown-item py-2" href="<?= BASE_URL ?>/auth/steam.php">🎮 Steam</a></li>
                        <li><a class="dropdown-item py-2" href="<?= BASE_URL ?>/kick.php">🟢 Kick</a></li>
                        <li><a class="dropdown-item py-2" href="<?= BASE_URL ?>/discord.php">💬 Discord</a></li>
                        <li><a class="dropdown-item py-2" href="<?= BASE_URL ?>/partidas.php">⚔️ Partidas</a></li>
                        <li><a class="dropdown-item py-2" href="<?= BASE_URL ?>/predicciones.php">🔮 Predicciones</a></li>
                        <li><hr class="dropdown-divider border-secondary"></li>
                        <li><a class="dropdown-item py-2 text-warning" href="<?= BASE_URL ?>/billetera/historial.php">📜 Movimientos</a></li>
                        <li><a class="dropdown-item py-2 text-success" href="<?= BASE_URL ?>/billetera/recargar.php">💳 Recargar</a></li>
                        <li><a class="dropdown-item py-2" href="<?= BASE_URL ?>/mascota.php">🐾 Mi mascota</a></li>
                        <li><a class="dropdown-item py-2 text-danger" href="<?= BASE_URL ?>/billetera/retirar.php">🏛️ Retirar</a></li>
                        <li><hr class="dropdown-divider border-secondary"></li>
                        <li><a class="dropdown-item py-2 text-info" href="<?= BASE_URL ?>/amigos.php">👥 Invitar amigos</a></li>
                        <li><hr class="dropdown-divider border-secondary"></li>
                        <li><a class="dropdown-item py-2 text-danger fw-bold" href="<?= BASE_URL ?>/auth/logout.php">🚪 Cerrar sesión</a></li>
                    </ul>
                </div>
            <?php else: ?>
                <div class="me-2">
                    <a href="<?= BASE_URL ?>/auth/login.php" class="btn btn-outline-light btn-sm">Iniciar Sesión</a>
                </div>
                <div>
                    <a href="<?= BASE_URL ?>/auth/register.php" class="btn btn-success btn-sm">Registrarse</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</nav>

<!-- Script global inalcanzable por errores de carga -->
<script>
function toggleMenu(event) {
    event.stopPropagation();
    const menu = document.getElementById('globalDropdownMenu');
    if (menu) {
        if (menu.style.display === 'none' || menu.style.display === '') {
            menu.style.display = 'block';
        } else {
            menu.style.display = 'none';
        }
    }
}

// Cerrar al hacer clic fuera del menú
window.addEventListener('click', function(e) {
    const menu = document.getElementById('globalDropdownMenu');
    if (menu && menu.style.display === 'block') {
        menu.style.display = 'none';
    }
});
</script>