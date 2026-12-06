<?php
// Panel de chat en vivo. Se incluye desde footer.php, así aparece en todas las páginas.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$chatUsuarioId = (int) ($_SESSION['usuario_id'] ?? 0);

// Token firmado que el servidor WebSocket verifica (el cliente no puede falsificar su id).
$chatToken = '';
$chatEnv = is_file(__DIR__ . '/../.env') ? (@parse_ini_file(__DIR__ . '/../.env') ?: []) : [];
if ($chatUsuarioId > 0) {
    $chatSecret = $chatEnv['CHAT_SECRET'] ?? '';
    if ($chatSecret === '') {
        $chatSecret = hash('sha256', 'chat|' . ($chatEnv['DB_PASS'] ?? '') . '|' . ($chatEnv['DB_NAME'] ?? 'dota_salas'));
    }
    $exp = time() + 6 * 3600;
    $chatToken = $chatUsuarioId . '.' . $exp . '.' . hash_hmac('sha256', $chatUsuarioId . '.' . $exp, $chatSecret);
}

$chatPort = (int) ($chatEnv['CHAT_PORT'] ?? 3001);
// En producción (HTTPS) pon CHAT_WS_URL=wss://tudominio.com/chat-ws en el .env (ver proxy de Nginx)
$chatWsUrl = (string) ($chatEnv['CHAT_WS_URL'] ?? '');
$chatRol = isset($rol_usuario) ? (string) $rol_usuario : '';
$chatNick = isset($nombre_usuario) ? (string) $nombre_usuario : '';
// ¿Está silenciado o baneado? Entonces en vez del cuadro de texto se muestra el aviso
$chatSancion = null;
if ($chatUsuarioId > 0 && isset($pdo) && function_exists('sancion_vigente')) {
    $chatSancion = sancion_vigente($pdo, $chatUsuarioId, 'ban') ?: sancion_vigente($pdo, $chatUsuarioId, 'silencio');
}
$chatV = @filemtime(__DIR__ . '/../public/assets/js/chat.js') ?: 1;
?>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/chat.css?v=<?= $chatV ?>">

<!-- Pestaña lateral para abrir el chat cuando está cerrado -->
<button type="button" id="sy-chat-open-btn" class="sy-chat-tab" aria-label="Abrir chat de La Pecera">
    <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M4 4h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H9l-5 4v-4H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/></svg>
    <span class="sy-chat-tab-text">Chat</span>
    <span id="sy-chat-unread" class="sy-chat-unread" hidden>0</span>
</button>

<aside id="sy-chat-drawer" class="sy-chat" data-usuario-id="<?= $chatUsuarioId ?>"
       data-token="<?= htmlspecialchars($chatToken, ENT_QUOTES) ?>"
       data-port="<?= $chatPort ?>"
       data-ws="<?= htmlspecialchars($chatWsUrl, ENT_QUOTES) ?>"
       data-rol="<?= htmlspecialchars($chatRol, ENT_QUOTES) ?>"
       data-nick="<?= htmlspecialchars($chatNick, ENT_QUOTES) ?>"
       aria-label="Chat de La Pecera">

    <header class="sy-chat-header">
        <img class="sy-chat-logo" src="<?= BASE_URL ?>/assets/images/logo-icono.png" alt="" width="30" height="30">
        <div class="sy-chat-heading">
            <strong>Chat de La Pecera</strong>
            <span class="sy-chat-online"><i id="sy-chat-dot" class="sy-chat-dot"></i><b id="sy-chat-online-count">0</b> en línea</span>
        </div>
        <button type="button" id="sy-chat-sound" class="sy-chat-icon-btn" title="Sonido de mensajes" aria-pressed="false">
            <svg viewBox="0 0 24 24" width="17" height="17" fill="currentColor" class="ico-on"><path d="M3 10v4h4l5 4V6L7 10H3zm13.5 2a4.5 4.5 0 0 0-2.5-4v8a4.5 4.5 0 0 0 2.5-4z"/></svg>
            <svg viewBox="0 0 24 24" width="17" height="17" fill="currentColor" class="ico-off"><path d="M3 10v4h4l5 4V6L7 10H3zm13.6 2l2.4-2.4-1.4-1.4-2.4 2.4-2.4-2.4-1.4 1.4 2.4 2.4-2.4 2.4 1.4 1.4 2.4-2.4 2.4 2.4 1.4-1.4z"/></svg>
        </button>
        <button type="button" id="sy-chat-close-btn" class="sy-chat-icon-btn" title="Minimizar (Esc)" aria-label="Minimizar chat">
            <svg viewBox="0 0 24 24" width="17" height="17" fill="currentColor"><path d="M8.6 5.6 10 4.2 17.8 12 10 19.8l-1.4-1.4L15 12z"/></svg>
        </button>
    </header>

    <div id="sy-chat-pinned" class="sy-chat-pinned" hidden>
        <div class="sy-chat-pinned-label">
            <svg viewBox="0 0 24 24" width="13" height="13" fill="currentColor"><path d="M14 3l7 7-2 1-3-1-4 4 1 5-2 2-3-6-5 5-1-1 5-5-6-3 2-2 5 1 4-4-1-3z"/></svg>
            Fijado
        </div>
        <div id="sy-chat-pinned-text" class="sy-chat-pinned-text"></div>
        <div class="sy-chat-pinned-actions">
            <a href="<?= BASE_URL ?>/billetera/recargar.php" class="sy-chat-pill is-green">Recargar saldo</a>
            <a href="<?= BASE_URL ?>/index.php" class="sy-chat-pill">Ver salas</a>
        </div>
    </div>

    <div id="sy-chat-status" class="sy-chat-status" hidden></div>

    <div class="sy-chat-stream">
        <div id="sy-chat-messages" class="sy-chat-messages" aria-live="polite">
            <div class="sy-chat-empty" id="sy-chat-empty">Conectando al chat…</div>
        </div>
        <button type="button" id="sy-chat-jump" class="sy-chat-jump" hidden>↓ Mensajes nuevos</button>
    </div>

    <footer class="sy-chat-footer">
        <?php if ($chatUsuarioId > 0 && $chatSancion): ?>
            <div class="sy-chat-login-hint">
                <?= $chatSancion['tipo'] === 'ban' ? '🚫 Estás baneado' : '🔇 Estás silenciado' ?>
                <?= htmlspecialchars(sancion_hasta_texto($chatSancion), ENT_QUOTES) ?>.
                Motivo: <?= htmlspecialchars($chatSancion['motivo'], ENT_QUOTES) ?>
            </div>
        <?php elseif ($chatUsuarioId > 0): ?>
            <div id="sy-chat-emojis" class="sy-chat-emojis" hidden></div>
            <div id="sy-chat-gifs" class="sy-chat-gifs" hidden>
                <input type="search" id="sy-chat-gif-q" class="sy-chat-gif-q" placeholder="Buscar GIF…" autocomplete="off">
                <div id="sy-chat-gif-grid" class="sy-chat-gif-grid"></div>
                <small class="sy-chat-gif-credit">vía Tenor</small>
            </div>
            <form id="sy-chat-form" class="sy-chat-form" autocomplete="off">
                <input type="text" id="sy-chat-input" class="sy-chat-input" maxlength="600"
                       placeholder="Escribe en la pecera…" aria-label="Mensaje">
                <span id="sy-chat-counter" class="sy-chat-counter" hidden></span>
                <button type="button" id="sy-chat-gif-btn" class="sy-chat-icon-btn sy-chat-gif-btn" title="GIF" aria-label="GIF" hidden>GIF</button>
                <button type="button" id="sy-chat-emoji-btn" class="sy-chat-icon-btn" title="Emojis" aria-label="Emojis">
                    <svg viewBox="0 0 24 24" width="19" height="19" fill="currentColor"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm-3.5 7a1.3 1.3 0 1 1 0 2.6 1.3 1.3 0 0 1 0-2.6zm7 0a1.3 1.3 0 1 1 0 2.6 1.3 1.3 0 0 1 0-2.6zM12 18a6 6 0 0 1-5.2-3h10.4A6 6 0 0 1 12 18z"/></svg>
                </button>
                <button type="submit" class="sy-chat-send" id="sy-chat-send" aria-label="Enviar">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M2 21l21-9L2 3v7l15 2-15 2z"/></svg>
                </button>
            </form>
        <?php else: ?>
            <div class="sy-chat-login-hint">
                <a href="<?= BASE_URL ?>/auth/login.php">Inicia sesión</a> para escribir en el chat.
            </div>
        <?php endif; ?>
    </footer>
</aside>

<script src="<?= BASE_URL ?>/assets/js/chat.js?v=<?= $chatV ?>"></script>
