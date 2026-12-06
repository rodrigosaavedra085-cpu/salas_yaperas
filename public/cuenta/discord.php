<?php
// public/cuenta/discord.php
// Vincula Discord con OAuth2. Esta misma página:
//   - muestra el estado,
//   - inicia la vinculación (?conectar=1),
//   - y recibe el regreso de Discord (?code=...).
//
// Requiere en config/config.php:
//   define('DISCORD_CLIENT_ID', '...');
//   define('DISCORD_CLIENT_SECRET', '...');
//   define('DISCORD_REDIRECT_URI', 'http://localhost:8080/cuenta/discord.php');

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

requiere_login();
$uid = (int) $_SESSION['usuario_id'];

$client_id     = defined('DISCORD_CLIENT_ID') ? DISCORD_CLIENT_ID : '';
$client_secret = defined('DISCORD_CLIENT_SECRET') ? DISCORD_CLIENT_SECRET : '';
$redirect_uri  = defined('DISCORD_REDIRECT_URI')
    ? DISCORD_REDIRECT_URI
    : BASE_URL . '/cuenta/discord.php';

$configurado = $client_id !== '' && $client_id !== 'PEGA_AQUI'
    && $client_secret !== '' && $client_secret !== 'PEGA_AQUI';

function discord_http(string $url, array $opciones): ?array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, $opciones + [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_USERAGENT      => 'SalasYaperas (https://salasyaperas.local, 1.0)',
    ]);
    $resp   = curl_exec($ch);
    $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false || $codigo >= 400) {
        return null;
    }
    $json = json_decode($resp, true);
    return is_array($json) ? $json : null;
}

function volver(): void
{
    header('Location: ' . BASE_URL . '/cuenta/discord.php');
    exit;
}

// --- Desvincular (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'desvincular') {
    if (!csrf_valido()) {
        set_flash('error', 'Sesión expirada. Inténtalo de nuevo.');
        volver();
    }
    $pdo->prepare('UPDATE usuarios SET discord_id = NULL, discord_username = NULL WHERE id = ?')->execute([$uid]);
    set_flash('ok', 'Discord desvinculado.');
    volver();
}

// --- Iniciar vinculación ---
if (isset($_GET['conectar'])) {
    if (!$configurado) {
        set_flash('error', 'Discord todavía no está configurado en el servidor.');
        volver();
    }
    $_SESSION['discord_state'] = bin2hex(random_bytes(16));
    $url = 'https://discord.com/oauth2/authorize?' . http_build_query([
        'client_id'     => $client_id,
        'redirect_uri'  => $redirect_uri,
        'response_type' => 'code',
        'scope'         => 'identify',
        'state'         => $_SESSION['discord_state'],
        'prompt'        => 'consent',
    ]);
    header('Location: ' . $url);
    exit;
}

// --- Regreso desde Discord ---
if (isset($_GET['error'])) {
    set_flash('error', 'Cancelaste la vinculación con Discord.');
    volver();
}

if (isset($_GET['code'])) {
    $state_ok = !empty($_SESSION['discord_state'])
        && isset($_GET['state'])
        && hash_equals($_SESSION['discord_state'], $_GET['state']);
    unset($_SESSION['discord_state']);

    if (!$state_ok || !$configurado) {
        set_flash('error', 'La respuesta de Discord no es válida. Inténtalo de nuevo.');
        volver();
    }

    $token = discord_http('https://discord.com/api/oauth2/token', [
        CURLOPT_POST       => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'grant_type'   => 'authorization_code',
            'code'         => $_GET['code'],
            'redirect_uri' => $redirect_uri,
        ]),
        CURLOPT_USERPWD    => $client_id . ':' . $client_secret,
    ]);

    if (!$token || empty($token['access_token'])) {
        set_flash('error', 'No se pudo completar el acceso con Discord.');
        volver();
    }

    $info = discord_http('https://discord.com/api/users/@me', [
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token['access_token']],
    ]);

    if (!$info || empty($info['id'])) {
        set_flash('error', 'No se pudo leer tu perfil de Discord.');
        volver();
    }

    $discord_id = (string) $info['id'];
    $discord_user = (string) ($info['username'] ?? '');

    try {
        $stmt = $pdo->prepare('SELECT id FROM usuarios WHERE discord_id = ? AND id <> ?');
        $stmt->execute([$discord_id, $uid]);
        if ($stmt->fetch()) {
            set_flash('error', 'Esa cuenta de Discord ya está vinculada a otro usuario.');
            volver();
        }

        $pdo->prepare('UPDATE usuarios SET discord_id = ?, discord_username = ? WHERE id = ?')
            ->execute([$discord_id, $discord_user, $uid]);
        set_flash('ok', '¡Discord vinculado correctamente!');
    } catch (PDOException $e) {
        set_flash('error', 'No se pudo guardar la vinculación. ¿Ejecutaste el SQL de migración?');
    }
    volver();
}

// --- Mostrar la página ---
$u = usuario_actual($pdo);
if (!$u) {
    header('Location: ' . BASE_URL . '/auth/logout.php');
    exit;
}
$discord_id       = $u['discord_id'] ?? null;
$discord_username = $u['discord_username'] ?? '';

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="yp-page">
    <?php mostrar_flash(); ?>

    <div class="yp-card">
        <h2 class="mb-1"><i class="bi bi-discord"></i> Cuenta de Discord</h2>
        <p class="yp-muted mb-4">Vincula tu Discord para que la comunidad y los administradores puedan contactarte.</p>

        <?php if ($discord_id): ?>
            <div class="yp-conn">
                <i class="bi bi-discord yp-conn-icon"></i>
                <div class="flex-grow-1">
                    <div class="fw-bold text-white">Discord vinculado</div>
                    <small class="yp-muted">
                        <?= $discord_username !== '' ? '@' . h($discord_username) . ' · ' : '' ?>ID: <?= h($discord_id) ?>
                    </small>
                </div>
                <form method="POST" onsubmit="return confirm('¿Desvincular tu cuenta de Discord?');">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="accion" value="desvincular">
                    <button type="submit" class="yp-btn-danger">Desvincular</button>
                </form>
            </div>
        <?php elseif ($configurado): ?>
            <div class="yp-conn">
                <i class="bi bi-discord yp-conn-icon"></i>
                <div class="flex-grow-1">
                    <div class="fw-bold text-white">Sin vincular</div>
                    <small class="yp-muted">Discord te pedirá permiso solo para ver tu nombre de usuario.</small>
                </div>
                <a class="yp-btn" href="<?= BASE_URL ?>/cuenta/discord.php?conectar=1">Vincular con Discord</a>
            </div>
        <?php else: ?>
            <div class="alert alert-warning mb-0">
                <strong>Falta configurar Discord en el servidor.</strong>
                <ol class="mb-0 mt-2 small">
                    <li>Entra a <code>discord.com/developers/applications</code> y crea una aplicación.</li>
                    <li>En <em>OAuth2</em> agrega este Redirect exactamente: <code><?= h($redirect_uri) ?></code></li>
                    <li>Copia el <em>Client ID</em> y el <em>Client Secret</em> en <code>config/config.php</code>.</li>
                </ol>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
