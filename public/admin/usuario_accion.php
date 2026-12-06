<?php
// public/admin/usuario_accion.php
// Acciones del panel de usuarios: banear, silenciar, dar/quitar saldo o bono y cambiar rol.
//  - Staff (admin y mod): banear / silenciar y levantarlos, SOLO a usuarios de rango menor.
//  - Solo admin: saldo, bono y roles.
// Todo va en una transacción y queda en la bitácora (admin_log).
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';

$actor    = requiere_staff($pdo);
$es_admin = ($actor['rol'] === 'admin');

$usuario_id = (int) ($_POST['usuario_id'] ?? 0);
$volver     = $usuario_id > 0 ? '/admin/usuario.php?id=' . $usuario_id : '/admin/usuarios.php';
exigir_post_csrf($volver);

$accion = (string) ($_POST['accion'] ?? '');

/** Limpia y valida el motivo escrito por el staff. */
function motivo_valido(string $crudo, int $max): string
{
    $m = trim(preg_replace('/\s+/u', ' ', $crudo));
    if (mb_strlen($m) < 3) {
        throw new RuntimeException('Escribe un motivo (mínimo 3 caracteres).');
    }
    return mb_substr($m, 0, $max);
}

try {
    if ($usuario_id <= 0) {
        throw new RuntimeException('Usuario no válido.');
    }

    $pdo->beginTransaction();

    // Sin FOR UPDATE a propósito: las salas bloquean primero la sala y luego al usuario;
    // aquí se mantiene ese mismo orden para no provocar bloqueos cruzados.
    $stmt = $pdo->prepare('SELECT id, nickname, rol FROM usuarios WHERE id = ?');
    $stmt->execute([$usuario_id]);
    $obj = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$obj) {
        throw new RuntimeException('El usuario no existe.');
    }

    $es_sancion = in_array($accion, ['ban', 'unban', 'silenciar', 'desilenciar'], true);
    if ($es_sancion) {
        if ((int) $obj['id'] === (int) $actor['id']) {
            throw new RuntimeException('No puedes sancionarte a ti mismo.');
        }
        if (rango_rol($actor['rol']) <= rango_rol($obj['rol'])) {
            throw new RuntimeException('No tienes rango suficiente para sancionar a un ' . $obj['rol'] . '.');
        }
    }

    $mensaje = '';

    switch ($accion) {
        /* ---------- Banear ---------- */
        case 'ban':
        case 'silenciar':
            $tipo   = ($accion === 'ban') ? 'ban' : 'silencio';
            $motivo = motivo_valido((string) ($_POST['motivo'] ?? ''), 255);
            $dur    = duraciones_sancion()[(string) ($_POST['duracion'] ?? '')] ?? null;
            if ($dur === null) {
                throw new RuntimeException('Elige una duración válida.');
            }
            if (sancion_vigente($pdo, $usuario_id, $tipo)) {
                throw new RuntimeException('Ese usuario ya tiene ' . ($tipo === 'ban' ? 'un baneo' : 'un silencio') . ' vigente. Levántalo primero si quieres cambiarlo.');
            }

            $expira = ($dur > 0) ? 'DATE_ADD(NOW(), INTERVAL ' . (int) $dur . ' MINUTE)' : 'NULL';   // $dur es entero de la lista blanca
            $pdo->prepare("INSERT INTO sanciones (usuario_id, tipo, motivo, creado_por, expira_en)
                           VALUES (?, ?, ?, ?, {$expira})")
                ->execute([$usuario_id, $tipo, $motivo, (int) $actor['id']]);

            $etiqueta = array_search($dur, duraciones_sancion(), true);
            registrar_admin_log($pdo, (int) $actor['id'], $usuario_id, $accion, $etiqueta . ' · ' . $motivo);
            $mensaje = ($tipo === 'ban' ? 'Usuario baneado' : 'Usuario silenciado') . ' (' . $etiqueta . ').';

            if ($tipo === 'ban') {
                // Sale de las salas que aún no empiezan, recuperando lo que pagó (cada moneda a su lugar)
                $stmt = $pdo->prepare("SELECT s.id FROM salas s
                                       WHERE s.estado IN ('esperando','llena')
                                         AND s.id IN (SELECT sala_id FROM sala_jugadores WHERE usuario_id = ?)
                                       ORDER BY s.id FOR UPDATE");
                $stmt->execute([$usuario_id]);
                $sacado = 0;
                foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $sid) {
                    $q = $pdo->prepare('SELECT pago_saldo, pago_bono FROM sala_jugadores WHERE sala_id = ? AND usuario_id = ? FOR UPDATE');
                    $q->execute([(int) $sid, $usuario_id]);
                    $pago = $q->fetch(PDO::FETCH_ASSOC);
                    if ($pago) {
                        $pdo->prepare('DELETE FROM sala_jugadores WHERE sala_id = ? AND usuario_id = ?')->execute([(int) $sid, $usuario_id]);
                        reembolsar_entrada($pdo, $usuario_id, $pago, 'Reembolso por baneo, sala #' . $sid);
                        $sacado++;
                    }
                }
                if ($sacado > 0) {
                    $mensaje .= ' Se le sacó de ' . $sacado . ' sala(s) en espera y se le reembolsó.';
                }
                $q = $pdo->prepare("SELECT COUNT(*) FROM sala_jugadores sj JOIN salas s ON s.id = sj.sala_id
                                    WHERE sj.usuario_id = ? AND s.estado IN ('draft','en_juego')");
                $q->execute([$usuario_id]);
                if ((int) $q->fetchColumn() > 0) {
                    $mensaje .= ' Ojo: está en una sala en curso; revísala en el panel.';
                }
            }
            break;

        /* ---------- Levantar baneo / silencio ---------- */
        case 'unban':
        case 'desilenciar':
            $tipo = ($accion === 'unban') ? 'ban' : 'silencio';
            $stmt = $pdo->prepare('UPDATE sanciones SET activo = 0, levantado_por = ?, levantado_en = NOW()
                                   WHERE usuario_id = ? AND tipo = ? AND ' . SQL_SANCION_VIGENTE);
            $stmt->execute([(int) $actor['id'], $usuario_id, $tipo]);
            if ($stmt->rowCount() < 1) {
                throw new RuntimeException('Ese usuario no tiene ' . ($tipo === 'ban' ? 'un baneo' : 'un silencio') . ' vigente.');
            }
            registrar_admin_log($pdo, (int) $actor['id'], $usuario_id, $accion, 'Levantado');
            $mensaje = ($tipo === 'ban' ? 'Baneo' : 'Silencio') . ' levantado.';
            break;

        /* ---------- Dar / quitar saldo o bono (solo admin) ---------- */
        case 'saldo':
            if (!$es_admin) {
                throw new RuntimeException('Solo un administrador puede modificar saldos.');
            }
            $moneda    = (($_POST['moneda'] ?? '') === 'bono') ? 'bono' : 'saldo';
            $operacion = (($_POST['operacion'] ?? '') === 'quitar') ? 'quitar' : 'dar';
            $monto     = round((float) str_replace(',', '.', (string) ($_POST['monto'] ?? '0')), 2);
            if (!is_finite($monto) || $monto <= 0 || $monto > 5000) {
                throw new RuntimeException('El monto debe ser mayor a 0 y hasta S/ 5000.');
            }
            $motivo = motivo_valido((string) ($_POST['motivo'] ?? ''), 150);
            $delta  = ($operacion === 'quitar') ? -$monto : $monto;

            $texto = ($moneda === 'bono')
                ? (($delta > 0 ? 'Bono otorgado: ' : 'Bono retirado: ') . $motivo)
                : ('Ajuste de la administración (' . ($delta > 0 ? '+' : '−') . '): ' . $motivo);
            $nuevo = ajustar_saldo($pdo, $usuario_id, $delta, 'ajuste', $texto, $moneda);

            registrar_admin_log($pdo, (int) $actor['id'], $usuario_id, 'saldo_' . $moneda,
                ($delta > 0 ? '+' : '−') . number_format($monto, 2) . ' · ' . $motivo);
            $mensaje = ($operacion === 'dar' ? 'Se acreditaron' : 'Se descontaron') . ' S/ ' . number_format($monto, 2)
                . ' de ' . ($moneda === 'bono' ? 'saldo bono' : 'saldo normal') . '. Nuevo total: S/ ' . number_format($nuevo, 2) . '.';
            break;

        /* ---------- Cambiar rol (solo admin) ---------- */
        case 'rol':
            if (!$es_admin) {
                throw new RuntimeException('Solo un administrador puede cambiar roles.');
            }
            $nuevo_rol = (string) ($_POST['rol'] ?? '');
            if (!in_array($nuevo_rol, ['cliente', 'socio', 'mod'], true)) {
                throw new RuntimeException('Rol no válido.');
            }
            if ((int) $obj['id'] === (int) $actor['id']) {
                throw new RuntimeException('No puedes cambiar tu propio rol.');
            }
            if ($obj['rol'] === 'admin') {
                throw new RuntimeException('El rol de un administrador no se cambia desde el panel.');
            }
            if ($obj['rol'] === $nuevo_rol) {
                throw new RuntimeException('Ese usuario ya tiene el rol ' . $nuevo_rol . '.');
            }
            $pdo->prepare('UPDATE usuarios SET rol = ? WHERE id = ?')->execute([$nuevo_rol, $usuario_id]);
            registrar_admin_log($pdo, (int) $actor['id'], $usuario_id, 'rol', $obj['rol'] . ' → ' . $nuevo_rol);
            $mensaje = 'Rol cambiado: ' . $obj['rol'] . ' → ' . $nuevo_rol . '.';
            break;

        default:
            throw new RuntimeException('Acción no válida.');
    }

    $pdo->commit();
    set_flash('ok', $mensaje);
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('error', $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('usuario_accion: ' . $e->getMessage());
    set_flash('error', 'Error inesperado. No se cambió nada.');
}

redirigir($volver);
