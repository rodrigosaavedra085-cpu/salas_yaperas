<?php
namespace App\Services;

class DiscordService
{
    private $botToken;
    private $guildId;

    public function __construct()
    {
        $this->botToken = defined('DISCORD_BOT_TOKEN') ? DISCORD_BOT_TOKEN : '';
        $this->guildId  = defined('DISCORD_GUILD_ID') ? DISCORD_GUILD_ID : '';
    }

    /** ¿Están el token y el servidor configurados? */
    public function configurado(): bool
    {
        return $this->botToken !== '' && strpos($this->botToken, 'PEGA_AQUI') === false
            && ctype_digit((string) $this->guildId);
    }

    /** Llamada genérica a la API. Devuelve ['status' => int, 'json' => array]. */
    private function api(string $metodo, string $ruta, array $cuerpo): array
    {
        for ($intento = 0; $intento < 2; $intento++) {
            $ch = curl_init('https://discord.com/api/v10' . $ruta);
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST  => $metodo,
                CURLOPT_POSTFIELDS     => json_encode($cuerpo),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_HTTPHEADER     => [
                    'Authorization: Bot ' . $this->botToken,
                    'Content-Type: application/json',
                    'User-Agent: DiscordBot (SalasYaperas, 1.0)',
                ],
            ]);
            $resp   = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $json = is_string($resp) ? json_decode($resp, true) : null;
            $json = is_array($json) ? $json : [];

            // Discord pide esperar (límite de peticiones): se espera y se reintenta una vez
            if ($status === 429 && $intento === 0) {
                usleep((int) (min((float) ($json['retry_after'] ?? 1), 3) * 1000000));
                continue;
            }
            return ['status' => $status, 'json' => $json];
        }
        return ['status' => 0, 'json' => []];
    }

    /**
     * Mueve a un usuario a un canal de voz.
     * Devuelve [true, ''] si funcionó, o [false, 'motivo'] si no.
     */
    public function moverUsuarioACanal($discordUserId, $channelId): array
    {
        if (!ctype_digit((string) $discordUserId) || !ctype_digit((string) $channelId)) {
            return [false, 'ID de Discord inválido'];
        }

        $r = $this->api(
            'PATCH',
            "/guilds/{$this->guildId}/members/{$discordUserId}",
            ['channel_id' => (string) $channelId]
        );

        if ($r['status'] >= 200 && $r['status'] < 300) {
            return [true, ''];
        }

        $codigo = (int) ($r['json']['code'] ?? 0);
        if ($codigo === 40032) {
            return [false, 'no está conectado a un canal de voz'];
        }
        if ($codigo === 10007 || $codigo === 10013) {
            return [false, 'no está en el servidor de Discord'];
        }
        if ($codigo === 50013 || $codigo === 50001) {
            return [false, 'el bot no tiene permiso'];
        }
        if ($r['status'] === 401) {
            return [false, 'token del bot inválido'];
        }
        if ($r['status'] === 0) {
            return [false, 'sin conexión con Discord'];
        }
        return [false, 'error de Discord ' . $r['status'] . '/' . $codigo];
    }

    /** Silencia (timeout) a un usuario en el servidor. */
    public function aislarUsuario($discordUserId, $minutos = 60): bool
    {
        if (!ctype_digit((string) $discordUserId)) {
            return false;
        }
        $r = $this->api(
            'PATCH',
            "/guilds/{$this->guildId}/members/{$discordUserId}",
            ['communication_disabled_until' => date('c', strtotime("+{$minutos} minutes"))]
        );
        return $r['status'] === 200;
    }
}
