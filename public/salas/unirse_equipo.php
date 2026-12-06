<?php
// public/salas/unirse_equipo.php
// El jugador paga la apuesta y entra a la sala.
//  - Solo por POST con token CSRF.
//  - Solo si la sala está abierta (esperando / llena).
//  - Los primeros N son titulares (N = jugadores del juego: 10 Dota/CS, 8 L4D2; mitad y mitad, por orden de llegada).
//    Los siguientes entran como reserva: pagan igual, y se les devuelve si no juegan.
//  - El cobro queda en el libro de movimientos. Se gasta primero el saldo BONO y luego el saldo normal;
//    lo pagado con cada moneda se guarda en sala_jugadores para reembolsar igual.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

requiere_login();

const MAX_EN_SALA   = 20; // titulares + reservas

$uid     = (int) $_SESSION['usuario_id'];
$sala_id = (int) ($_POST['sala_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $sala_id <= 0) {
    redirigir('/index.php');
}
$volver = '/salas/ver.php?id=' . $sala_id;
exigir_post_csrf($volver);

try {
    $pdo->beginTransaction();

    // Bloquear la sala: dos personas entrando a la vez se atienden una detrás de otra
    $stmt = $pdo->prepare('SELECT * FROM salas WHERE id = ? FOR UPDATE');
    $stmt->execute([$sala_id]);
    $sala = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$sala) {
        throw new RuntimeException('Sala no encontrada.');
    }
    if (!in_array($sala['estado'], ['esperando', 'llena'], true)) {
        throw new RuntimeException('Esta sala ya no admite jugadores.');
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM sala_jugadores WHERE sala_id = ? AND usuario_id = ?');
    $stmt->execute([$sala_id, $uid]);
    if ((int) $stmt->fetchColumn() > 0) {
        throw new RuntimeException('Ya estás registrado en esta sala.');
    }

    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS total,
               SUM(tipo_slot = 'titular') AS titulares
        FROM sala_jugadores WHERE sala_id = ?
    ");
    $stmt->execute([$sala_id]);
    $conteo    = $stmt->fetch(PDO::FETCH_ASSOC);
    $total     = (int) $conteo['total'];
    $titulares = (int) $conteo['titulares'];

    if ($total >= MAX_EN_SALA) {
        throw new RuntimeException('La sala está completa (incluida la lista de espera).');
    }

    $max_titulares = jugadores_por_sala($sala);

    if ($titulares < $max_titulares) {
        $tipo   = 'titular';
        // Entra al equipo con menos jugadores; después puede cambiarse o un capitán lo jala.
        $eq_actual = equipos_de_sala($pdo, $sala_id);
        $equipo    = (count($eq_actual['dire']) < count($eq_actual['radiant'])) ? 'dire' : 'radiant';
    } else {
        $tipo   = 'reserva';
        $equipo = 'radiant'; // la columna es obligatoria; para reservas no se usa
    }

    $costo = round((float) $sala['monto_apuesta'], 2);

    // Cobro (bono primero, luego saldo normal) + registro en movimientos
    try {
        $pago = cobrar_entrada($pdo, $uid, $costo, 'Entrada a sala #' . $sala_id . ' (' . $sala['titulo'] . ')');
    } catch (RuntimeException $e) {
        if ($e->getMessage() === 'Saldo insuficiente.') {
            $pdo->rollBack();
            redirigir_msg('/billetera/recargar.php',
                'Saldo insuficiente: necesitas S/ ' . number_format($costo, 2) . ' entre saldo y bono para entrar a esta sala.');
        }
        throw $e;
    }

    $pdo->prepare('INSERT INTO sala_jugadores (sala_id, usuario_id, equipo, tipo_slot, pago_saldo, pago_bono) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$sala_id, $uid, $equipo, $tipo, $pago['saldo'], $pago['bono']]);

    $pdo->commit();

    if ($costo <= 0) {
        $mensaje = ($tipo === 'titular')
            ? 'Te uniste como titular a la sala amistosa. ¡Entrada gratis!'
            : 'La sala tiene ' . $max_titulares . ' titulares: entraste en la lista de espera (sala amistosa, gratis).';
        redirigir_msg($volver, $mensaje);
    }
    $detalle = ($pago['bono'] > 0)
        ? 'S/ ' . number_format($pago['bono'], 2) . ' de tu saldo bono'
          . ($pago['saldo'] > 0 ? ' y S/ ' . number_format($pago['saldo'], 2) . ' de tu saldo' : '')
        : 'S/ ' . number_format($pago['saldo'], 2);
    $mensaje = ($tipo === 'titular')
        ? 'Te uniste como titular. Se descontaron ' . $detalle . '.'
        : 'La sala tiene ' . $max_titulares . ' titulares: entraste en la lista de espera. Se descontaron '
          . $detalle . ' y se te devolverán si no juegas.';
    redirigir_msg($volver, $mensaje);

} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg($volver, $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('unirse_equipo: ' . $e->getMessage()); // el detalle queda en el log, no en pantalla
    redirigir_msg($volver, 'No se pudo procesar tu entrada. No se te cobró nada.');
}
