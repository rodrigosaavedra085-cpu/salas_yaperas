<?php
namespace App\Services;

class Billetera {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    /**
     * Obtiene el saldo actual de un usuario.
     */
    public function obtenerSaldo($usuario_id) {
        $stmt = $this->pdo->prepare("SELECT saldo FROM usuarios WHERE id = ?");
        $stmt->execute([$usuario_id]);
        $resultado = $stmt->fetch();
        
        return $resultado ? floatval($resultado['saldo']) : 0.00;
    }

    /**
     * Solicita un retiro de dinero de forma segura usando transacciones (Evita doble gasto).
     */
    public function solicitarRetiro($usuario_id, $monto, $numero_yape) {
        if ($monto <= 0) {
            throw new \Exception("El monto del retiro debe ser mayor a cero.");
        }

        try {
            $this->pdo->beginTransaction();

            // Bloquear el registro del usuario para lectura exclusiva durante la transacción
            $stmt = $this->pdo->prepare("SELECT saldo FROM usuarios WHERE id = ? FOR UPDATE");
            $stmt->execute([$usuario_id]);
            $user = $stmt->fetch();

            if (!$user || floatval($user['saldo']) < $monto) {
                throw new \Exception("Saldo insuficiente para realizar el retiro.");
            }

            $saldo_anterior = floatval($user['saldo']);
            $saldo_resultante = $saldo_anterior - $monto;

            // 1. Descontar el saldo inmediatamente (congelar fondos)
            $updateStmt = $this->pdo->prepare("UPDATE usuarios SET saldo = ? WHERE id = ?");
            $updateStmt->execute([$saldo_resultante, $usuario_id]);

            // 2. Registrar la solicitud en la tabla de retiros
            $retiroStmt = $this->pdo->prepare("INSERT INTO retiros (usuario_id, monto, numero_yape, estado) VALUES (?, ?, ?, 'pendiente')");
            $retiroStmt->execute([$usuario_id, $monto, $numero_yape]);

            // 3. Registrar el movimiento en el libro contable
            $movStmt = $this->pdo->prepare("INSERT INTO movimientos (usuario_id, tipo, monto, saldo_anterior, saldo_resultante, descripcion) VALUES (?, 'retiro', ?, ?, ?, ?)");
            $movStmt->execute([$usuario_id, $monto, $saldo_anterior, $saldo_resultante, "Solicitud de retiro por Yape a N° " . $numero_yape]);

            $this->pdo->commit();
            return true;

        } catch (\Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Obtiene el historial completo de movimientos (libro contable) de un usuario.
     */
    public function obtenerHistorialMovimientos($usuario_id) {
        $stmt = $this->pdo->prepare("SELECT * FROM movimientos WHERE usuario_id = ? ORDER BY fecha DESC");
        $stmt->execute([$usuario_id]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
}