<?php
// public/auth/steam.php
// Vincula la cuenta de Steam con OpenID. Esta misma página hace dos cosas:
//   1) sin parámetros  -> manda al usuario a Steam para que inicie sesión
//   2) con openid_mode -> Steam regresa aquí y validamos la respuesta

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/openid.php';

requiere_login();

function steam_fallo(string $mensaje): void
{
    set_flash('error', $mensaje);
    header('Location: ' . BASE_URL . '/cuenta/steam.php');
    exit;
}

/** Intenta obtener la foto de perfil pública de Steam (sin API key). */
function steam_avatar(string $steamid): ?string
{
    $ctx = stream_context_create(['http' => ['timeout' => 4]]);
    $xml = @file_get_contents("https://steamcommunity.com/profiles/{$steamid}?xml=1", false, $ctx);
    if (!$xml) {
        return null;
    }
    $perfil = @simplexml_load_string($xml);
    if (!$perfil || empty($perfil->avatarFull)) {
        return null;
    }
    $url = (string) $perfil->avatarFull;
    return str_starts_with($url, 'https://') ? $url : null;
}

$uid    = (int) $_SESSION['usuario_id'];
$openid = new LightOpenID($_SERVER['HTTP_HOST']);

// Paso 1: ir a Steam
if (empty($_GET['openid_mode'])) {
    header('Location: ' . $openid->authUrl());
    exit;
}

if ($_GET['openid_mode'] === 'cancel') {
    steam_fallo('Cancelaste la vinculación con Steam.');
}

// Paso 2: Steam nos devolvió al usuario
if ($_GET['openid_mode'] !== 'id_res') {
    steam_fallo('Respuesta inválida de Steam.');
}

foreach (['openid_signed', 'openid_sig', 'openid_assoc_handle', 'openid_claimed_id', 'openid_return_to'] as $campo) {
    if (empty($_GET[$campo])) {
        steam_fallo('Respuesta incompleta de Steam. Inténtalo de nuevo.');
    }
}

// La respuesta debe haber sido pensada para ESTE sitio y ESTA página
$retorno    = parse_url($_GET['openid_return_to']);
$hostActual = explode(':', $_SERVER['HTTP_HOST'])[0];
if (($retorno['host'] ?? '') !== $hostActual || ($retorno['path'] ?? '') !== BASE_PATH . '/auth/steam.php') {
    steam_fallo('La respuesta de Steam no corresponde a este sitio.');
}

if (!$openid->validate()) {
    steam_fallo('Steam no pudo validar tu identidad. Inténtalo de nuevo.');
}

$steamid = $openid->getSteamID64();
if (!$steamid) {
    steam_fallo('No se pudo leer tu SteamID.');
}

try {
    $stmt = $pdo->prepare('SELECT steam_id, avatar FROM usuarios WHERE id = ?');
    $stmt->execute([$uid]);
    $yo = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$yo) {
        steam_fallo('Usuario no encontrado.');
    }

    // Si ya tenía una cuenta vinculada, no se puede cambiar por otra
    if (!empty($yo['steam_id']) && $yo['steam_id'] !== $steamid) {
        steam_fallo('Tu cuenta ya tiene otra cuenta de Steam vinculada. Contacta a soporte si necesitas cambiarla.');
    }

    // Esa cuenta de Steam no puede estar en otro usuario
    $stmt = $pdo->prepare('SELECT id FROM usuarios WHERE steam_id = ? AND id <> ?');
    $stmt->execute([$steamid, $uid]);
    if ($stmt->fetch()) {
        steam_fallo('Esa cuenta de Steam ya está vinculada a otro usuario.');
    }

    $pdo->prepare('UPDATE usuarios SET steam_id = ? WHERE id = ?')->execute([$steamid, $uid]);

    // Si no tiene foto de perfil, usar la de Steam
    if (empty($yo['avatar'])) {
        $avatar = steam_avatar($steamid);
        if ($avatar) {
            $pdo->prepare('UPDATE usuarios SET avatar = ? WHERE id = ?')->execute([$avatar, $uid]);
        }
    }
} catch (PDOException $e) {
    steam_fallo('No se pudo guardar la vinculación. ¿Ejecutaste el SQL de migración?');
}

set_flash('ok', '¡Steam vinculado correctamente!');
header('Location: ' . BASE_URL . '/cuenta/steam.php');
exit;
