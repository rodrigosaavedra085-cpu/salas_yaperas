/**
 * Servidor de chat en vivo (WebSocket) - La Pecera
 *
 * Configuración por variables de entorno (o lee ../.env si existe):
 *   DB_HOST, DB_USER, DB_PASS, DB_NAME, CHAT_PORT, CHAT_SECRET
 */
const http = require('http');
const fs = require('fs');
const path = require('path');
const crypto = require('crypto');
const WebSocket = require('ws');
const mysql = require('mysql2/promise');

/* ---------- Configuración (.env opcional) ---------- */
function cargarEnv() {
    const ruta = path.join(__dirname, '..', '.env');
    const out = {};
    try {
        fs.readFileSync(ruta, 'utf8').split(/\r?\n/).forEach((linea) => {
            const m = linea.match(/^\s*([A-Z0-9_]+)\s*=\s*"?([^"#\r\n]*)"?/i);
            if (m) out[m[1]] = m[2].trim();
        });
    } catch (_) { /* sin .env: se usan variables de entorno */ }
    return out;
}
const fileEnv = cargarEnv();
const cfg = (k, def) => process.env[k] ?? fileEnv[k] ?? def;

const PORT = Number(cfg('CHAT_PORT', 3001));
const DB = {
    host: cfg('DB_HOST', '127.0.0.1'),
    user: cfg('DB_USER', 'root'),
    password: cfg('DB_PASS', ''),
    database: cfg('DB_NAME', 'dota_salas')
};
// El host "db" solo existe dentro de Docker; si corres node en tu PC, se usa 127.0.0.1
if (DB.host === 'db' && !fs.existsSync('/.dockerenv')) DB.host = '127.0.0.1';
// Debe ser el mismo cálculo que en includes/chat_panel.php
const SECRET = cfg('CHAT_SECRET', '') ||
    crypto.createHash('sha256').update('chat|' + DB.password + '|' + DB.database).digest('hex');

const MAX_LEN = 300;           // texto normal
const MAX_URL = 600;           // enlaces de GIF (las URLs de Discord son largas)
const MAX_MENSAJES = Number(cfg('CHAT_MAX_MENSAJES', 100));   // solo se guardan los últimos N
const TENOR_KEY = cfg('CHAT_TENOR_KEY', '');                  // opcional: buscador de GIF
const MIN_INTERVAL_MS = 700;   // anti-flood por conexión

const pool = mysql.createPool({ ...DB, waitForConnections: true, connectionLimit: 10, charset: 'utf8mb4' });

/* ---------- Token firmado (lo emite PHP con la sesión del usuario) ---------- */
function verificarToken(token) {
    if (typeof token !== 'string') return 0;
    const [uid, exp, firma] = token.split('.');
    if (!uid || !exp || !firma) return 0;
    const esperado = crypto.createHmac('sha256', SECRET).update(uid + '.' + exp).digest('hex');
    const a = Buffer.from(firma);
    const b = Buffer.from(esperado);
    if (a.length !== b.length || !crypto.timingSafeEqual(a, b)) return 0;
    if (Number(exp) < Math.floor(Date.now() / 1000)) return 0;
    return Number(uid) || 0;
}

/* ---------- Base de datos ---------- */
async function prepararTabla() {
    await pool.query(`
        CREATE TABLE IF NOT EXISTS chat_mensajes (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            usuario_id INT NOT NULL,
            mensaje VARCHAR(300) NOT NULL,
            creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_creado (creado_en)
        ) CHARACTER SET utf8mb4
    `);
    // Las URLs de GIF de Discord pueden pasar de 300 caracteres
    try { await pool.query('ALTER TABLE chat_mensajes MODIFY mensaje VARCHAR(600) NOT NULL'); }
    catch (e) { console.error('[chat] no se pudo ampliar la columna mensaje:', e.message); }
    await pool.query(`
        CREATE TABLE IF NOT EXISTS chat_config (
            clave VARCHAR(50) PRIMARY KEY,
            valor VARCHAR(500) NOT NULL
        ) CHARACTER SET utf8mb4
    `);
}

async function obtenerFijado() {
    const [r] = await pool.query("SELECT valor FROM chat_config WHERE clave = 'fijado' LIMIT 1");
    return r.length ? r[0].valor : '';
}

async function guardarFijado(texto) {
    if (!texto) await pool.query("DELETE FROM chat_config WHERE clave = 'fijado'");
    else await pool.query(
        "INSERT INTO chat_config (clave, valor) VALUES ('fijado', ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)",
        [texto]);
}

// Conserva solo los últimos MAX_MENSAJES mensajes; el resto se elimina
async function limpiarMensajesViejos() {
    try {
        await pool.query(
            `DELETE FROM chat_mensajes WHERE id <= (
                SELECT id FROM (SELECT id FROM chat_mensajes ORDER BY id DESC LIMIT 1 OFFSET ?) t
             )`, [MAX_MENSAJES]);
    } catch (err) {
        console.error('[chat] limpieza:', err.message);
    }
}

async function obtenerHistorial() {
    const [rows] = await pool.query(`
        SELECT m.id, m.usuario_id, m.mensaje, UNIX_TIMESTAMP(m.creado_en) AS ts,
               u.nickname, u.rol, u.avatar, GREATEST(IFNULL(u.mmr_core,0), IFNULL(u.mmr_support,0)) AS mmr
        FROM (
            SELECT id, usuario_id, mensaje, creado_en
            FROM chat_mensajes
            ORDER BY id DESC
            LIMIT ${MAX_MENSAJES}
        ) m
        JOIN usuarios u ON u.id = m.usuario_id
        ORDER BY m.id ASC
    `);
    return rows;
}

/* ---------- GIF (Discord / Tenor / Giphy) ---------- */
const GIF_HOSTS = [
    'media.tenor.com', 'c.tenor.com', 'media1.tenor.com',
    'media.giphy.com', 'i.giphy.com', 'media0.giphy.com', 'media1.giphy.com', 'media2.giphy.com',
    'media3.giphy.com', 'media4.giphy.com',
    'cdn.discordapp.com', 'media.discordapp.net'
];

function parseUrl(t) {
    if (!/^https:\/\/\S+$/i.test(t)) return null;
    try { return new URL(t); } catch (_) { return null; }
}
// URL directa de imagen/GIF en un host permitido
function esGifDirecto(t) {
    const u = parseUrl(t);
    return !!u && GIF_HOSTS.includes(u.hostname) && /\.(gif|webp|png|jpe?g)$/i.test(u.pathname);
}
// Enlace "tenor.com/view/...-gif-123456" (el que copia Discord): hay que resolverlo con la API
function idTenorView(t) {
    const u = parseUrl(t);
    if (!u || !/^(www\.)?tenor\.com$/.test(u.hostname) || !u.pathname.startsWith('/view/')) return null;
    const m = u.pathname.match(/(\d{6,})\/?$/);
    return m ? m[1] : null;
}

const TENOR = 'https://tenor.googleapis.com/v2';
async function tenorFetch(ruta) {
    const r = await fetch(`${TENOR}/${ruta}&key=${encodeURIComponent(TENOR_KEY)}&client_key=la_pecera`, {
        signal: AbortSignal.timeout(5000)
    });
    if (!r.ok) throw new Error('Tenor HTTP ' + r.status);
    return r.json();
}
async function resolverTenor(id) {
    const j = await tenorFetch(`posts?ids=${id}&media_filter=gif`);
    return j.results && j.results[0] && j.results[0].media_formats.gif.url;
}
async function buscarGifs(q) {
    const ruta = q
        ? `search?q=${encodeURIComponent(q)}&limit=18&media_filter=tinygif,gif&contentfilter=medium&locale=es_PE`
        : `featured?limit=18&media_filter=tinygif,gif&contentfilter=medium&locale=es_PE`;
    const j = await tenorFetch(ruta);
    return (j.results || []).map((r) => ({
        preview: r.media_formats.tinygif && r.media_formats.tinygif.url,
        url: r.media_formats.gif && r.media_formats.gif.url
    })).filter((x) => x.preview && x.url);
}

/* ---------- WebSocket ---------- */
const server = http.createServer((req, res) => {
    res.writeHead(200, { 'Content-Type': 'text/plain' });
    res.end('OK');
});
const wss = new WebSocket.Server({ server });

function enviar(ws, payload) {
    if (ws.readyState === WebSocket.OPEN) ws.send(JSON.stringify(payload));
}

function broadcast(payload) {
    const raw = JSON.stringify(payload);
    wss.clients.forEach((c) => { if (c.readyState === WebSocket.OPEN) c.send(raw); });
}

function broadcastOnlineCount() {
    const ids = new Set();
    let invitados = 0;
    wss.clients.forEach((c) => {
        if (c.readyState !== WebSocket.OPEN) return;
        if (c.userId) ids.add(c.userId); else invitados++;
    });
    broadcast({ type: 'online_count', count: ids.size + invitados });
}

const SELECT_USER = `SELECT id, nickname, rol, avatar,
    GREATEST(IFNULL(mmr_core,0), IFNULL(mmr_support,0)) AS mmr FROM usuarios WHERE id = ? LIMIT 1`;
const esStaff = (rol) => rol === 'admin' || rol === 'mod';

wss.on('connection', async (ws) => {
    ws.isAlive = true;
    ws.lastMsgAt = 0;
    ws.userId = 0;
    ws.on('pong', () => { ws.isAlive = true; });

    broadcastOnlineCount();

    try {
        enviar(ws, { type: 'history', mensajes: await obtenerHistorial() });
        enviar(ws, { type: 'pinned', texto: await obtenerFijado() });
        enviar(ws, { type: 'config', gifs: !!TENOR_KEY, max: MAX_MENSAJES });
    } catch (err) {
        console.error('[chat] historial:', err.message);
        enviar(ws, { type: 'error', mensaje: 'No se pudo cargar el historial del chat.' });
    }

    ws.on('message', async (data) => {
        let parsed;
        try { parsed = JSON.parse(data.toString()); } catch (_) { return; }
        if (!parsed) return;

        const cid = parsed.cid; // id local del cliente para confirmar su mensaje
        const fallo = (mensaje) => enviar(ws, { type: 'error', cid, mensaje });

        // El usuario sale SIEMPRE del token firmado, nunca de lo que diga el cliente
        const usuarioId = verificarToken(parsed.token);

        /* --- Identificarse (para contar conectados sin duplicar pestañas) --- */
        if (parsed.type === 'hello') {
            ws.userId = usuarioId;
            return broadcastOnlineCount();
        }

        if (!usuarioId) return fallo('Sesión de chat inválida o vencida. Recarga la página.');

        try {
            const [users] = await pool.query(SELECT_USER, [usuarioId]);
            if (!users.length) return fallo('Usuario no encontrado.');
            const user = users[0];

            /* --- Borrar mensaje (dueño, mod o admin) --- */
            if (parsed.type === 'delete_message') {
                const id = Number(parsed.id || 0);
                if (!id) return;
                const [r] = await pool.query('SELECT usuario_id FROM chat_mensajes WHERE id = ? LIMIT 1', [id]);
                if (!r.length) return;
                if (r[0].usuario_id !== user.id && !esStaff(user.rol)) return fallo('No tienes permiso.');
                await pool.query('DELETE FROM chat_mensajes WHERE id = ?', [id]);
                return broadcast({ type: 'message_deleted', id });
            }

            /* --- Buscador de GIF (solo si hay CHAT_TENOR_KEY) --- */
            if (parsed.type === 'gif_search') {
                if (!TENOR_KEY) return;
                const t = Date.now();
                if (t - (ws.lastGifAt || 0) < 800) return;
                ws.lastGifAt = t;
                try {
                    const items = await buscarGifs(String(parsed.q || '').slice(0, 50));
                    return enviar(ws, { type: 'gif_results', items });
                } catch (e) {
                    console.error('[chat] tenor:', e.message);
                    return fallo('No se pudo cargar el buscador de GIF.');
                }
            }

            if (parsed.type !== 'chat_message') return;

            /* --- Baneados y silenciados no pueden escribir (la tabla 'sanciones' la llena el panel de admin) --- */
            const [sanc] = await pool.query(
                `SELECT tipo, motivo, expira_en FROM sanciones
                 WHERE usuario_id = ? AND tipo IN ('ban','silencio') AND activo = 1
                   AND (expira_en IS NULL OR expira_en > NOW())
                 ORDER BY (tipo = 'ban') DESC, id DESC LIMIT 1`, [user.id]);
            if (sanc.length) {
                const hasta = sanc[0].expira_en
                    ? 'hasta el ' + new Date(sanc[0].expira_en).toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' })
                    : 'de forma permanente';
                return fallo((sanc[0].tipo === 'ban' ? 'Tu cuenta está baneada ' : 'Estás silenciado ')
                    + hasta + '. Motivo: ' + sanc[0].motivo);
            }

            let texto = String(parsed.mensaje || '').replace(/\s+/g, ' ').trim();
            if (!texto) return;

            // ¿El mensaje es solo un enlace de GIF?
            if (/^https:\/\/\S+$/i.test(texto)) {
                const tid = idTenorView(texto);
                if (tid) {
                    if (!TENOR_KEY) return fallo('Pega el enlace directo del GIF (clic derecho → Copiar dirección de imagen).');
                    try {
                        const url = await resolverTenor(tid);
                        if (!url) return fallo('No se encontró ese GIF.');
                        texto = url;
                    } catch (e) {
                        console.error('[chat] tenor:', e.message);
                        return fallo('No se pudo cargar ese GIF.');
                    }
                }
            }
            texto = esGifDirecto(texto) ? texto.slice(0, MAX_URL) : texto.slice(0, MAX_LEN);

            const ahora = Date.now();
            if (ahora - ws.lastMsgAt < MIN_INTERVAL_MS) return fallo('Vas muy rápido, espera un momento.');
            ws.lastMsgAt = ahora;

            /* --- Comandos de moderación --- */
            if (texto.startsWith('/fijar') || texto.startsWith('/desfijar')) {
                if (!esStaff(user.rol)) return fallo('Solo moderadores y admins pueden fijar mensajes.');
                const nuevo = texto.startsWith('/desfijar') ? '' : texto.slice(6).trim();
                await guardarFijado(nuevo);
                return broadcast({ type: 'pinned', texto: nuevo });
            }

            const [ins] = await pool.query(
                'INSERT INTO chat_mensajes (usuario_id, mensaje) VALUES (?, ?)', [user.id, texto]);

            if (ins.insertId % 10 === 0) limpiarMensajesViejos();

            broadcast({
                type: 'new_message',
                cid,
                mensaje: {
                    id: ins.insertId,
                    usuario_id: user.id,
                    nickname: user.nickname,
                    rol: user.rol,
                    avatar: user.avatar,
                    mmr: user.mmr,
                    mensaje: texto,
                    ts: Math.floor(Date.now() / 1000)
                }
            });
        } catch (err) {
            console.error('[chat] mensaje:', err.message);
            fallo('El servidor no pudo procesar tu mensaje.');
        }
    });

    ws.on('close', broadcastOnlineCount);
    ws.on('error', (e) => console.error('[chat] socket:', e.message));
});

// Cierra conexiones muertas (cada 30 s)
setInterval(() => {
    wss.clients.forEach((ws) => {
        if (!ws.isAlive) return ws.terminate();
        ws.isAlive = false;
        ws.ping();
    });
}, 30000);


(async () => {
    try {
        await prepararTabla();
        await limpiarMensajesViejos();
        console.log(`[chat] BD ok (${DB.user}@${DB.host}/${DB.database})`);
    } catch (err) {
        console.error('[chat] No se pudo conectar a la BD:', err.message);
        console.error('[chat] Revisa DB_HOST / DB_USER / DB_PASS en .env');
    }
    server.listen(PORT, () => {
        console.log('[chat] WebSocket escuchando en puerto ' + PORT);
        console.log(`[chat] v3 · límite ${MAX_MENSAJES} mensajes · GIF directos: sí · buscador Tenor: ${TENOR_KEY ? 'sí' : 'no'}`);
    });
})();
