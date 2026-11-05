<?php
// config/database.php

// Ruta hacia el archivo .env en la raíz del proyecto
$envPath = __DIR__ . '/../.env';

if (file_exists($envPath)) {
    $env = parse_ini_file($envPath);
    $host = $env['DB_HOST'] ?? 'localhost';
    $dbname = $env['DB_NAME'] ?? 'dota_salas';
    $username = $env['DB_USER'] ?? 'root';
    $password = $env['DB_PASS'] ?? '';
} else {
    // Valores por defecto por seguridad si faltara el .env
    $host = 'db'; // Ajusta a 'localhost' o 'db' según tu contenedor de Docker
    $dbname = 'dota_salas';
    $username = 'root';
    $password = 'root';
}

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password, [
        // Configurar el modo de error de PDO para excepciones
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        // Configurar el modo de fetch predeterminado
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);

    // Cargar automáticamente las clases de la carpeta src/
    require_once __DIR__ . '/autoload.php';

} catch (PDOException $e) {
    die("Error de conexión a la base de datos: " . $e->getMessage());
}
?>