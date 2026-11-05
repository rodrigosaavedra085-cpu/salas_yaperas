<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Vaciar la sesión y borrar su cookie
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();

// La raíz web es la carpeta public/, así que el inicio es /index.php
header('Location: /index.php');
exit;
