<?php
namespace App\Models;

use App\Services\DiscordService;
use PDO;

class Sala
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    public function obtenerPorId($sala_id)
    {
        $stmt = $this->pdo->prepare('SELECT * FROM salas WHERE id = ?');
        $stmt->execute([$sala_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /** Primer par de canales (1, 2, 3...) que no esté usado por otra sala en juego. */
    private function primerParLibre(): ?int
    {
        if (!defined('DISCORD_CHANNELS')) {
            return null;
        }
        $pares = array_keys(DISCORD_CHANNELS['radiant'] ?? []);
        sort($pares);

        $usados = $this->pdo
            ->query("SELECT canales_par FROM salas WHERE estado = 'en_juego' AND canales_par IS NOT NULL")
            ->fetchAll(PDO::FETCH_COLUMN);
        $usados = array_map('intval', $usados);

        foreach ($pares as $par) {
            if (!in_array((int) $par, $usados, true) && isset(DISCORD_CHANNELS['dire'][$par])) {
                return (int) $par;
            }
        }
        return null;
    }

    /**
     * Pasa la sala a "en_juego", le asigna un par de canales de voz y fija el equipo
     * de cada titular (primeros 5 Radiant, siguientes 5 Dire).
     * No mueve a nadie en Discord: eso lo hace moverJugadoresDeSala().
     *
     * Devuelve ['ok' => bool, 'mensaje' => string, 'par' => int|null].
     */
    public function iniciarPartida(int $sala_id, int $minimo_titulares = 10): array
    {
        // Candado para que dos salas iniciadas a la vez no tomen el mismo par de canales
        $this->pdo->query("SELECT GET_LOCK('yaperas_canales', 5)")->fetchColumn();

        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare('SELECT * FROM salas WHERE id = ? FOR UPDATE');
            $stmt->execute([$sala_id]);
            $sala = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$sala) {
                $this->pdo->rollBack();
                return ['ok' => false, 'mensaje' => 'Sala no encontrada.', 'par' => null];
            }
            // Se puede iniciar desde la espera, o desde un draft que ya terminó (sin turno pendiente)
            $draft_terminado = ($sala['estado'] === 'draft' && empty($sala['draft_turno']));
            if (!in_array($sala['estado'], ['esperando', 'llena'], true) && !$draft_terminado) {
                $this->pdo->rollBack();
                $motivo = ($sala['estado'] === 'draft') ? 'el draft todavía no terminó' : 'estado: ' . $sala['estado'];
                return ['ok' => false, 'mensaje' => 'Esta sala no se puede iniciar ahora (' . $motivo . ').', 'par' => null];
            }

            $eq = equipos_de_sala($this->pdo, $sala_id);
            $titulares = count($eq['radiant']) + count($eq['dire']);
            if ($titulares < $minimo_titulares) {
                $this->pdo->rollBack();
                return ['ok' => false, 'mensaje' => 'Faltan ' . ($minimo_titulares - $titulares) . ' jugadores titulares para iniciar.', 'par' => null];
            }

            $par = $this->primerParLibre();
            if ($par === null) {
                $this->pdo->rollBack();
                return ['ok' => false, 'mensaje' => 'No hay canales de voz libres: todos están en uso por otras salas.', 'par' => null];
            }

            $this->pdo->prepare("UPDATE salas SET estado = 'en_juego', canales_par = ? WHERE id = ?")
                ->execute([$par, $sala_id]);

            // Guardar el equipo definitivo de cada titular
            $upd = $this->pdo->prepare('UPDATE sala_jugadores SET equipo = ? WHERE id = ?');
            foreach ($eq['radiant'] as $j) {
                $upd->execute(['radiant', $j['registro_id']]);
            }
            foreach ($eq['dire'] as $j) {
                $upd->execute(['dire', $j['registro_id']]);
            }

            $this->pdo->commit();
            return ['ok' => true, 'mensaje' => '', 'par' => $par];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'mensaje' => 'No se pudo iniciar la sala. ¿Ejecutaste el SQL de migración (canales_par)?', 'par' => null];
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('yaperas_canales')")->fetchColumn();
        }
    }

    /**
     * Mueve en Discord a los titulares de una sala en juego a su canal (Radiant o Dire).
     * Devuelve ['ok', 'error', 'movidos', 'total', 'fallos' => ['Nick (motivo)', ...]].
     */
    public function moverJugadoresDeSala(int $sala_id): array
    {
        $sala = $this->obtenerPorId($sala_id);
        if (!$sala || $sala['estado'] !== 'en_juego' || empty($sala['canales_par'])) {
            return ['ok' => false, 'error' => 'La sala no está en juego o no tiene canales asignados.', 'movidos' => 0, 'total' => 0, 'fallos' => []];
        }

        $par = (int) $sala['canales_par'];
        $discord = new DiscordService();
        if (!$discord->configurado() || !isset(DISCORD_CHANNELS['radiant'][$par], DISCORD_CHANNELS['dire'][$par])) {
            return ['ok' => false, 'error' => 'El bot de Discord no está configurado.', 'movidos' => 0, 'total' => 0, 'fallos' => []];
        }

        $stmt = $this->pdo->prepare("
            SELECT sj.equipo, u.nickname, u.discord_id
            FROM sala_jugadores sj
            JOIN usuarios u ON u.id = sj.usuario_id
            WHERE sj.sala_id = ? AND sj.tipo_slot = 'titular' AND sj.equipo IN ('radiant', 'dire')
            ORDER BY sj.id ASC
        ");
        $stmt->execute([$sala_id]);
        $jugadores = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $movidos = 0;
        $fallos  = [];
        foreach ($jugadores as $j) {
            if (empty($j['discord_id'])) {
                $fallos[] = $j['nickname'] . ' (no vinculó Discord)';
                continue;
            }
            $canal = DISCORD_CHANNELS[$j['equipo']][$par];
            [$ok, $motivo] = $discord->moverUsuarioACanal($j['discord_id'], $canal);
            if ($ok) {
                $movidos++;
            } else {
                $fallos[] = $j['nickname'] . ' (' . $motivo . ')';
            }
        }

        return ['ok' => true, 'error' => '', 'movidos' => $movidos, 'total' => count($jugadores), 'fallos' => $fallos];
    }

    /**
     * Devuelve a todos los jugadores de la sala al canal de lobby/oficina.
     * NO cambia el estado de la sala ni toca dinero.
     */
    public function regresarALobby(int $sala_id): array
    {
        $discord = new DiscordService();
        if (!$discord->configurado() || !defined('DISCORD_CHANNEL_LOBBY') || DISCORD_CHANNEL_LOBBY === '') {
            return ['ok' => false, 'error' => 'El bot o el canal de lobby no están configurados.', 'movidos' => 0, 'total' => 0, 'fallos' => []];
        }

        $stmt = $this->pdo->prepare("
            SELECT u.nickname, u.discord_id
            FROM sala_jugadores sj
            JOIN usuarios u ON u.id = sj.usuario_id
            WHERE sj.sala_id = ? AND sj.tipo_slot = 'titular'
            ORDER BY sj.id ASC
        ");
        $stmt->execute([$sala_id]);
        $jugadores = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $movidos = 0;
        $fallos  = [];
        foreach ($jugadores as $j) {
            if (empty($j['discord_id'])) {
                continue;
            }
            [$ok, $motivo] = $discord->moverUsuarioACanal($j['discord_id'], DISCORD_CHANNEL_LOBBY);
            if ($ok) {
                $movidos++;
            } else {
                $fallos[] = $j['nickname'] . ' (' . $motivo . ')';
            }
        }

        return ['ok' => true, 'error' => '', 'movidos' => $movidos, 'total' => count($jugadores), 'fallos' => $fallos];
    }
}
