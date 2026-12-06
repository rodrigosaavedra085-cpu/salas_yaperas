<?php
// public/admin/finalizar_sala.php
// El admin o mod declara al ganador: se pagan los premios, se devuelve la apuesta a las reservas,
// la sala queda "finalizada" y los jugadores vuelven al lobby de Discord.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

use App\Models\Sala;

requiere_staff($pdo);
exigir_post_csrf('/admin/index.php');

$sala_id = (int) ($_POST['sala_id'] ?? 0);
$ganador = $_POST['ganador'] ?? '';

if ($sala_id <= 0 || !in_array($ganador, ['radiant', 'dire'], true)) {
    redirigir_msg('/admin/index.php', 'Datos inválidos para finalizar la sala.');
}

try {
    $pdo->beginTransaction();

    // Bloquear la sala: si dos admins pulsan a la vez, el segundo ve "finalizada" y no paga de nuevo
    $stmt = $pdo->prepare('SELECT * FROM salas WHERE id = ? FOR UPDATE');
    $stmt->execute([$sala_id]);
    $sala = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$sala) {
        throw new RuntimeException('La sala no existe.');
    }
    if ($sala['estado'] !== 'en_juego') {
        throw new RuntimeException('Solo se puede declarar ganador en una sala en juego (estado actual: ' . $sala['estado'] . ').');
    }

    $eq = equipos_de_sala($pdo, $sala_id);
    $ganadores = $eq[$ganador];
    if (!$ganadores) {
        throw new RuntimeException('No hay jugadores en el equipo ganador.');
    }

    $titulares = count($eq['radiant']) + count($eq['dire']);
    $monto     = round((float) $sala['monto_apuesta'], 2);
    $es_gratis = sala_es_gratis($sala);
    $premio    = 0.0;
    $comision_real = 0.0;

    if (!$es_gratis) {
        // Reparto según el tipo de sala: con comisión, sin comisión o con bono (ver calcular_reparto)
        $rep = calcular_reparto($sala, $titulares, count($ganadores));
        if ($rep['neto'] <= 0) {
            throw new RuntimeException('La apuesta no cubre la comisión de la plataforma.');
        }
        $premio = $rep['premio'];

        // Parte del pozo que se pagó con saldo BONO (dinero que la casa regaló, no efectivo recibido)
        $pozo_bono = 0.0;
        foreach (array_merge($eq['radiant'], $eq['dire']) as $t) {
            $pozo_bono += (float) $t['pago_bono'];
        }
        $pozo_bono = round($pozo_bono, 2);

        // Resultado real de la plataforma: comisión + centavos sobrantes − bono (puede ser negativo en salas con bono)
        $comision_real = round($rep['pozo'] - $premio * count($ganadores), 2);
        $pdo->prepare('INSERT INTO comisiones (sala_id, titulares, monto, pozo_bono) VALUES (?, ?, ?, ?)')
            ->execute([$sala_id, $titulares, $comision_real, $pozo_bono]);

        // El premio SIEMPRE se paga en saldo normal: si el ganador entró con bono, ese bono se "convierte"
        // en dinero retirable al ganar.
        foreach ($ganadores as $g) {
            $conv = ((float) $g['pago_bono'] > 0) ? ' · incluye bono convertido en saldo' : '';
            ajustar_saldo($pdo, (int) $g['usuario_id'], $premio, 'premio',
                'Premio sala #' . $sala_id . ' (' . ucfirst($ganador) . ')' . $conv);
        }

        // Reservas (y cualquiera sin equipo) pagaron la entrada pero no jugaron: se devuelve cada moneda a su lugar
        foreach (array_merge($eq['reservas'], $eq['pool']) as $r) {
            reembolsar_entrada($pdo, (int) $r['usuario_id'], $r,
                'Reembolso por reserva, sala #' . $sala_id);
        }
    }

    $pdo->prepare("UPDATE salas SET estado = 'finalizada', ganador = ? WHERE id = ?")
        ->execute([$ganador, $sala_id]);

    $pdo->commit();
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg('/admin/index.php', 'Error: ' . $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirigir_msg('/admin/index.php', 'Error inesperado al finalizar la sala. No se pagó nada.');
}

// Fuera de la transacción: si Discord falla, el dinero ya quedó bien pagado
(new Sala($pdo))->regresarALobby($sala_id);

if ($es_gratis) {
    redirigir_msg('/admin/index.php',
        'Sala amistosa #' . $sala_id . ' finalizada. Ganó ' . ucfirst($ganador) . ' (sin premios).');
}

redirigir_msg('/admin/index.php',
    'Sala #' . $sala_id . ' finalizada. Premio de S/ ' . number_format($premio, 2) . ' a cada jugador de ' . ucfirst($ganador) . '. Comisión de la plataforma: S/ ' . number_format($comision_real, 2) . '.');
