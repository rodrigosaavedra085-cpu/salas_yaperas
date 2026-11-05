<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/database.php';

// Validar inicio de sesión
if (!isset($_SESSION['usuario_id'])) {
    header('Location: /auth/login.php');
    exit;
}

$usuario_id = $_SESSION['usuario_id'];
$sala_id = isset($_REQUEST['sala_id']) ? intval($_REQUEST['sala_id']) : 0;

if ($sala_id <= 0) {
    header('Location: /index.php');
    exit;
}

try {
    $pdo->beginTransaction();

    // 1. Obtener los datos de la sala
    $stmt_sala = $pdo->prepare("SELECT * FROM salas WHERE id = ? FOR UPDATE");
    $stmt_sala->execute([$sala_id]);
    $sala = $stmt_sala->fetch();

    if (!$sala) {
        $pdo->rollBack();
        header('Location: /index.php?msg=Sala no encontrada');
        exit;
    }

    // 2. Verificar si el usuario ya está en la sala
    $stmt_check = $pdo->prepare("SELECT id FROM sala_jugadores WHERE sala_id = ? AND usuario_id = ?");
    $stmt_check->execute([$sala_id, $usuario_id]);
    if ($stmt_check->fetch()) {
        $pdo->rollBack();
        header("Location: ver.php?id={$sala_id}&msg=Ya estás registrado en esta sala");
        exit;
    }

    // 3. Validar cantidad de jugadores (máximo 20)
    $stmt_count = $pdo->prepare("SELECT COUNT(*) FROM sala_jugadores WHERE sala_id = ?");
    $stmt_count->execute([$sala_id]);
    if ($stmt_count->fetchColumn() >= 20) {
        $pdo->rollBack();
        header("Location: ver.php?id={$sala_id}&msg=La sala se encuentra llena");
        exit;
    }

    // 4. Obtener y verificar el saldo actual en la Base de Datos
    $stmt_user = $pdo->prepare("SELECT saldo FROM usuarios WHERE id = ? FOR UPDATE");
    $stmt_user->execute([$usuario_id]);
    $saldo_actual = $stmt_user->fetchColumn();

    $costo_entrada = floatval($sala['monto_apuesta']);

    if ($saldo_actual < $costo_entrada) {
        $pdo->rollBack();
        header("Location: /billetera/recargar.php?msg=Saldo insuficiente (requieres S/ " . number_format($costo_entrada, 2) . ")");
        exit;
    }

    // 5. Descontar saldo en la Base de Datos (Corregido)
    $nuevo_saldo = $saldo_actual - $costo_entrada;
    $stmt_descuento = $pdo->prepare("UPDATE usuarios SET saldo = ? WHERE id = ?");
    $stmt_descuento->execute([$nuevo_saldo, $usuario_id]);

    // 6. Actualizar la variable de sesión para refrescar el navbar al instante
    $_SESSION['saldo'] = $nuevo_saldo;

    // 7. Registrar al jugador
    $stmt_join = $pdo->prepare("INSERT INTO sala_jugadores (sala_id, usuario_id) VALUES (?, ?)");
    $stmt_join->execute([$sala_id, $usuario_id]);

    $pdo->commit();

    header("Location: ver.php?id={$sala_id}&msg=Te has unido con éxito. Se descontaron S/ " . number_format($costo_entrada, 2));
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    header("Location: ver.php?id={$sala_id}&msg=Error al procesar la entrada: " . $e->getMessage());
    exit;
}