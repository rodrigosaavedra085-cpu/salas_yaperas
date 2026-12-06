<?php
// config/config.php

// Iniciar sesión
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Ruta base del proyecto
// Ruta base del proyecto (se detecta sola):
//  - XAMPP en subcarpeta  -> http://localhost:8080/salas_yaperas/public
//  - Docker / VirtualHost -> http://localhost:8080
if (!defined('BASE_URL')) {
    $__esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $__host    = $_SERVER['HTTP_HOST'] ?? 'localhost:8080';

    $__docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
    $__public  = realpath(__DIR__ . '/../public') ?: '';
    $__docRoot = rtrim(str_replace('\\', '/', $__docRoot), '/');
    $__public  = rtrim(str_replace('\\', '/', $__public), '/');

    $__basePath = '';
    if ($__docRoot !== '' && stripos($__public, $__docRoot) === 0) {
        $__basePath = substr($__public, strlen($__docRoot));
    }

    define('BASE_PATH', $__basePath); // ej: /salas_yaperas/public  (o vacío)
    define('BASE_URL', ($__esHttps ? 'https://' : 'http://') . $__host . $__basePath);
}

// Datos de Yape
define('YAPE_NUMERO', '963988858');
define('YAPE_TITULAR', 'Fernando saavedra');

// Credenciales PRIVADAS (client secret, token del bot...). Viven en config/secrets.php,
// un archivo que NO se sube a Git: cada persona tiene el suyo (copia secrets.example.php).
if (is_file(__DIR__ . '/secrets.php')) {
    require_once __DIR__ . '/secrets.php';
}
foreach (['DISCORD_CLIENT_ID', 'DISCORD_CLIENT_SECRET', 'DISCORD_BOT_TOKEN'] as $__c) {
    if (!defined($__c)) {
        define($__c, '');   // vacío = Discord sin configurar (la página avisa, no se rompe)
    }
}

// Discord OAuth: esta URL debe estar registrada tal cual en el portal de Discord > OAuth2 > Redirects
define('DISCORD_REDIRECT_URI', BASE_URL . '/cuenta/discord.php');

// Servidor y canales de Discord (no son secretos)
define('DISCORD_GUILD_ID', '1471659591820513313');

// Canal Lobby
define('DISCORD_CHANNEL_LOBBY', '1474268059098284237');

// Canales de voz por equipo
define('DISCORD_CHANNELS', [
    'radiant' => [
        1 => '1471677574538330164',
        2 => '1471763561251606631',
        3 => '1471763798523121704'
    ],
    'dire' => [
        1 => '1471677676417843231',
        2 => '1471763691098607687',
        3 => '1471763856694050886'
    ]
]);
