<?php
// config/config.php

// Iniciar sesión en todas las páginas que incluyan este archivo
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Ruta base del proyecto ajustada al puerto 8080
define('BASE_URL', 'http://localhost:8080');

// Datos de Yape para las recargas
define('YAPE_NUMERO', '963988858');
define('YAPE_TITULAR', 'Fernando saavedra');

// Credenciales de la aplicación de Discord
define('DISCORD_CLIENT_ID', '1563791967694098482');
define('DISCORD_CLIENT_SECRET', '1ZnIErAf6z-3Q_AY3ShoyUV6ZTYVktH8');
define('DISCORD_REDIRECT_URI', 'http://localhost:8080/cuenta/discord.php');

// Configuración del Bot y Servidor de Discord
define('DISCORD_BOT_TOKEN', 'MTU2Mzc5MTk2NzY5NDA5ODQ4Mg.GvGhWF.1L9OMOBy2KcrlHPf_ztLzT5qua70wQImTX9rJA');
define('DISCORD_GUILD_ID', '1471659591820513313');


// Canal de voz al que regresan los jugadores al finalizar la partida (Lobby / Oficina)
define('DISCORD_CHANNEL_LOBBY', '1474268059098284237');

// Mapeo de canales de voz por equipo y número de sala (1v1, 2v2, 3v3)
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
?>