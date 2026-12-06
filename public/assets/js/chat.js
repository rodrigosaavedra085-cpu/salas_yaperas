/* Chat global - La Pecera */
(function () {
    'use strict';

    const drawer = document.getElementById('sy-chat-drawer');
    if (!drawer) return;

    const $ = (id) => document.getElementById(id);
    const openBtn = $('sy-chat-open-btn');
    const closeBtn = $('sy-chat-close-btn');
    const soundBtn = $('sy-chat-sound');
    const messagesEl = $('sy-chat-messages');
    const countEl = $('sy-chat-online-count');
    const dotEl = $('sy-chat-dot');
    const statusEl = $('sy-chat-status');
    const unreadEl = $('sy-chat-unread');
    const jumpBtn = $('sy-chat-jump');
    const pinnedEl = $('sy-chat-pinned');
    const pinnedTextEl = $('sy-chat-pinned-text');
    const formEl = $('sy-chat-form');
    const inputEl = $('sy-chat-input');
    const sendBtn = $('sy-chat-send');
    const emojiBtn = $('sy-chat-emoji-btn');
    const emojiBox = $('sy-chat-emojis');
    const counterEl = $('sy-chat-counter');
    const gifBtn = $('sy-chat-gif-btn');
    const gifBox = $('sy-chat-gifs');
    const gifQ = $('sy-chat-gif-q');
    const gifGrid = $('sy-chat-gif-grid');

    const usuarioId = Number(drawer.dataset.usuarioId || 0);
    const token = drawer.dataset.token || '';
    const port = drawer.dataset.port || '3001';
    const miRol = (drawer.dataset.rol || '').toLowerCase();
    const miNick = drawer.dataset.nick || '';
    const esStaff = miRol === 'admin' || miRol === 'mod';
    const MAX = 300;
    let maxDom = 100;   // el servidor lo confirma en 'config'
    const wsCustom = drawer.dataset.ws || '';

    const store = {
        get(k) { try { return localStorage.getItem(k); } catch (_) { return null; } },
        set(k, v) { try { localStorage.setItem(k, v); } catch (_) {} }
    };

    let socket = null;
    let reconnectTimer = null;
    let unread = 0;
    let cidSeq = 0;
    let sound = store.get('sy_chat_sound') === '1';
    const pending = new Map();

    /* ---------- Abrir / cerrar ---------- */
    const isOpen = () => document.body.classList.contains('sy-chat-open');

    function setOpen(open) {
        document.body.classList.toggle('sy-chat-open', open);
        store.set('sy_chat_open', open ? '1' : '0');
        if (open) {
            unread = 0;
            renderUnread();
            scrollBottom(true);
            if (inputEl && window.innerWidth > 991) setTimeout(() => inputEl.focus(), 250);
        }
    }

    openBtn.addEventListener('click', () => setOpen(true));
    closeBtn.addEventListener('click', () => setOpen(false));
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        if (emojiBox && !emojiBox.hidden) emojiBox.hidden = true;
        else if (isOpen()) setOpen(false);
    });
    // Abierto por defecto en pantallas grandes la primera vez
    const saved = store.get('sy_chat_open');
    setOpen(saved === null ? window.innerWidth > 1200 : saved === '1');

    function renderUnread() {
        unreadEl.hidden = unread === 0;
        unreadEl.textContent = unread > 99 ? '99+' : unread;
    }

    /* ---------- Sonido ---------- */
    function renderSound() { soundBtn.setAttribute('aria-pressed', sound ? 'true' : 'false'); }
    renderSound();
    soundBtn.addEventListener('click', () => {
        sound = !sound;
        store.set('sy_chat_sound', sound ? '1' : '0');
        renderSound();
        if (sound) beep();
    });

    let audioCtx = null;
    function beep() {
        try {
            audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
            const o = audioCtx.createOscillator();
            const g = audioCtx.createGain();
            o.type = 'sine';
            o.frequency.setValueAtTime(880, audioCtx.currentTime);
            o.frequency.exponentialRampToValueAtTime(1320, audioCtx.currentTime + 0.08);
            g.gain.setValueAtTime(0.07, audioCtx.currentTime);
            g.gain.exponentialRampToValueAtTime(0.0001, audioCtx.currentTime + 0.18);
            o.connect(g).connect(audioCtx.destination);
            o.start();
            o.stop(audioCtx.currentTime + 0.2);
        } catch (_) { /* sin audio */ }
    }

    /* ---------- Scroll ---------- */
    const distanciaAlFondo = () => messagesEl.scrollHeight - messagesEl.scrollTop - messagesEl.clientHeight;

    function scrollBottom(force) {
        if (force || distanciaAlFondo() < 140) {
            messagesEl.scrollTop = messagesEl.scrollHeight;
            jumpBtn.hidden = true;
        } else {
            jumpBtn.hidden = false;
        }
    }
    messagesEl.addEventListener('scroll', () => { if (distanciaAlFondo() < 40) jumpBtn.hidden = true; });
    jumpBtn.addEventListener('click', () => scrollBottom(true));

    /* ---------- Estado ---------- */
    function setStatus(text, isError) {
        if (!text) { statusEl.hidden = true; return; }
        statusEl.textContent = text;
        statusEl.hidden = false;
        statusEl.classList.toggle('is-error', !!isError);
    }

    function setOnline(on) {
        dotEl.classList.toggle('is-on', on);
        if (sendBtn) sendBtn.disabled = !on;
        setStatus(on ? '' : 'Reconectando al chat…');
    }

    /* ---------- Render de mensajes ---------- */
    const formatHora = (ts) => (ts ? new Date(Number(ts) * 1000) : new Date())
        .toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', hour12: false });

    const EMOJI_RE = /^(?:\p{Extended_Pictographic}|‍|️|\s){1,6}$/u;

    // Mismos hosts que el servidor: solo se incrustan imágenes de Discord, Tenor y Giphy
    const GIF_HOSTS = ['media.tenor.com', 'c.tenor.com', 'media1.tenor.com', 'media.giphy.com', 'i.giphy.com',
        'media0.giphy.com', 'media1.giphy.com', 'media2.giphy.com', 'media3.giphy.com', 'media4.giphy.com',
        'cdn.discordapp.com', 'media.discordapp.net'];
    function esGif(t) {
        if (!/^https:\/\/\S+$/i.test(t)) return false;
        try {
            const u = new URL(t);
            return GIF_HOSTS.includes(u.hostname) && /\.(gif|webp|png|jpe?g)$/i.test(u.pathname);
        } catch (_) { return false; }
    }

    // Texto -> nodos seguros (sin innerHTML). Resalta @menciones.
    function renderBody(texto) {
        const body = document.createElement('div');
        body.className = 'sy-chat-body';
        if (esGif(texto)) {
            const img = document.createElement('img');
            img.className = 'sy-chat-gif';
            img.src = texto;
            img.alt = 'GIF';
            img.loading = 'lazy';
            img.referrerPolicy = 'no-referrer';
            img.addEventListener('load', () => scrollBottom(false));
            img.addEventListener('error', () => { img.replaceWith(document.createTextNode('[GIF no disponible]')); });
            body.appendChild(img);
            return body;
        }
        if (EMOJI_RE.test(texto)) {
            const s = document.createElement('span');
            s.className = 'only-emoji';
            s.textContent = texto;
            body.appendChild(s);
            return body;
        }
        let last = 0;
        const re = /@([\p{L}\p{N}_.\- ]{2,30}?)(?=$|[\s,.!?;:])/gu;
        let m;
        while ((m = re.exec(texto)) !== null) {
            if (m.index > last) body.append(texto.slice(last, m.index));
            const span = document.createElement('span');
            span.className = 'mention' + (miNick && m[1].toLowerCase() === miNick.toLowerCase() ? ' me' : '');
            span.textContent = '@' + m[1];
            body.appendChild(span);
            last = m.index + m[0].length;
        }
        if (last < texto.length) body.append(texto.slice(last));
        return body;
    }

    function buildMessage(msg, opts) {
        opts = opts || {};
        const nick = String(msg.nickname || 'Usuario');
        const rol = String(msg.rol || '').toLowerCase();
        const mine = usuarioId > 0 && Number(msg.usuario_id) === usuarioId;
        const mencion = !mine && miNick && msg.mensaje &&
            msg.mensaje.toLowerCase().includes('@' + miNick.toLowerCase());

        const row = document.createElement('div');
        row.className = 'sy-chat-msg' + (mine ? ' is-mine' : '') + (mencion ? ' is-mention' : '') +
            (opts.pending ? ' is-pending' : '') + (rol === 'admin' || rol === 'mod' ? ' is-' + rol : '');
        if (msg.id) row.dataset.id = msg.id;
        row.dataset.mencion = mencion ? '1' : '';

        const av = document.createElement('div');
        av.className = 'sy-chat-avatar';
        if (msg.avatar && /^https?:\/\//i.test(msg.avatar)) {
            const img = document.createElement('img');
            img.src = msg.avatar;
            img.alt = '';
            img.loading = 'lazy';
            img.referrerPolicy = 'no-referrer';
            img.onerror = () => { img.remove(); av.textContent = nick.charAt(0); };
            av.appendChild(img);
        } else {
            av.textContent = nick.charAt(0);
        }

        const content = document.createElement('div');
        content.className = 'sy-chat-content';

        const meta = document.createElement('div');
        meta.className = 'sy-chat-meta';

        if (['admin', 'mod', 'socio'].includes(rol)) {
            const b = document.createElement('span');
            b.className = 'sy-chat-badge sy-badge-' + rol;
            b.textContent = rol;
            meta.appendChild(b);
        }

        const nickEl = document.createElement('span');
        nickEl.className = 'sy-chat-nick';
        nickEl.textContent = nick;
        nickEl.title = nick;
        meta.appendChild(nickEl);

        if (Number(msg.mmr) > 0) {
            const mmr = document.createElement('span');
            mmr.className = 'sy-chat-mmr';
            mmr.textContent = '★ ' + Number(msg.mmr);
            mmr.title = 'MMR';
            meta.appendChild(mmr);
        }

        const timeEl = document.createElement('span');
        timeEl.className = 'sy-chat-time';
        timeEl.textContent = formatHora(msg.ts);
        meta.appendChild(timeEl);

        content.append(meta, renderBody(String(msg.mensaje || '')));
        row.append(av, content);

        // Botón borrar: dueño del mensaje, mod o admin
        if (msg.id && (mine || esStaff)) {
            const del = document.createElement('button');
            del.type = 'button';
            del.className = 'sy-chat-del';
            del.title = 'Borrar mensaje';
            del.textContent = '✕';
            del.addEventListener('click', () => send({ type: 'delete_message', id: msg.id }));
            row.appendChild(del);
        }
        return row;
    }

    function clearEmpty() { const e = $('sy-chat-empty'); if (e) e.remove(); }

    function appendMessage(msg, opts) {
        clearEmpty();
        const el = buildMessage(msg, opts);
        messagesEl.appendChild(el);
        while (messagesEl.children.length > maxDom) messagesEl.firstElementChild.remove();
        scrollBottom(opts && opts.force);
        return el;
    }

    function showEmptyIfNeeded() {
        if (messagesEl.children.length === 0) {
            const e = document.createElement('div');
            e.id = 'sy-chat-empty';
            e.className = 'sy-chat-empty';
            e.textContent = 'La pecera está tranquila 🐟 ¡Escribe el primer mensaje!';
            messagesEl.appendChild(e);
        }
    }

    function setPinned(texto) {
        pinnedEl.hidden = !texto;
        pinnedTextEl.textContent = texto || '';
    }

    /* ---------- WebSocket ---------- */
    function send(obj) {
        if (!socket || socket.readyState !== WebSocket.OPEN) return false;
        socket.send(JSON.stringify(Object.assign({ token }, obj)));
        return true;
    }

    function connect() {
        const proto = location.protocol === 'https:' ? 'wss:' : 'ws:';
        // En producción: wss://tudominio.com/chat-ws (CHAT_WS_URL). En local: ws://localhost:3001
        socket = new WebSocket(wsCustom || (proto + '//' + (location.hostname || 'localhost') + ':' + port));

        socket.addEventListener('open', () => {
            setOnline(true);
            if (token) send({ type: 'hello' });
        });

        socket.addEventListener('message', (event) => {
            let data;
            try { data = JSON.parse(event.data); } catch (_) { return; }

            switch (data.type) {
                case 'online_count':
                    countEl.textContent = Number(data.count || 0);
                    break;

                case 'history':
                    messagesEl.innerHTML = '';
                    pending.clear();
                    (data.mensajes || []).forEach((m) => appendMessage(m, { force: true }));
                    showEmptyIfNeeded();
                    scrollBottom(true);
                    break;

                case 'config':
                    if (data.max) maxDom = Number(data.max);
                    if (gifBtn) gifBtn.hidden = !data.gifs;
                    break;

                case 'gif_results':
                    if (window.__syRenderGifs) window.__syRenderGifs(data.items || []);
                    break;

                case 'pinned':
                    setPinned(data.texto);
                    break;

                case 'message_deleted': {
                    const el = messagesEl.querySelector('[data-id="' + Number(data.id) + '"]');
                    if (el) el.remove();
                    showEmptyIfNeeded();
                    break;
                }

                case 'new_message': {
                    const m = data.mensaje;
                    if (!m) break;
                    const mine = Number(m.usuario_id) === usuarioId;
                    const wait = data.cid && pending.get(data.cid);
                    if (wait) {
                        const real = buildMessage(m);
                        wait.replaceWith(real);
                        pending.delete(data.cid);
                        scrollBottom(true);
                    } else {
                        const el = appendMessage(m, { force: mine });
                        if (!mine) {
                            if (!isOpen()) { unread++; renderUnread(); }
                            if (sound) beep();
                        }
                    }
                    break;
                }

                case 'error': {
                    const wait = data.cid && pending.get(data.cid);
                    if (wait) {
                        wait.classList.remove('is-pending');
                        wait.classList.add('is-failed');
                        pending.delete(data.cid);
                    }
                    setStatus(data.mensaje || 'No se pudo enviar el mensaje.', true);
                    setTimeout(() => { if (socket && socket.readyState === WebSocket.OPEN) setStatus(''); }, 4000);
                    break;
                }
            }
        });

        socket.addEventListener('close', () => {
            setOnline(false);
            countEl.textContent = '0';
            pending.forEach((el) => { el.classList.remove('is-pending'); el.classList.add('is-failed'); });
            pending.clear();
            clearTimeout(reconnectTimer);
            reconnectTimer = setTimeout(connect, 2500);
        });

        socket.addEventListener('error', () => socket.close());
    }

    /* ---------- Escribir ---------- */
    if (formEl && inputEl) {
        formEl.addEventListener('submit', (e) => {
            e.preventDefault();
            let texto = inputEl.value.trim();
            if (!texto) return;
            if (!/^https:\/\/\S+$/i.test(texto)) texto = texto.slice(0, MAX);

            if (!socket || socket.readyState !== WebSocket.OPEN) {
                setStatus('Sin conexión con el chat. Reintentando…', true);
                return;
            }

            const cid = 'c' + Date.now() + '-' + (++cidSeq);
            const esComando = /^\/(fijar|desfijar)/.test(texto);
            if (!esComando) {
                const el = appendMessage({
                    usuario_id: usuarioId,
                    nickname: miNick || 'Yo',
                    rol: miRol,
                    mensaje: texto,
                    ts: Math.floor(Date.now() / 1000)
                }, { pending: true, force: true });
                pending.set(cid, el);
            }

            send({ type: 'chat_message', cid, mensaje: texto });
            inputEl.value = '';
            updateCounter();
            emojiBox.hidden = true;
            inputEl.focus();
        });

        function updateCounter() {
            const v = inputEl.value.trim();
            const left = /^https:\/\/\S+$/i.test(v) ? 999 : MAX - inputEl.value.length;
            counterEl.hidden = left > 60;
            counterEl.textContent = left;
        }
        inputEl.addEventListener('input', updateCounter);

        /* Emojis */
        const EMOJIS = ['😀','😂','🤣','😅','😎','🤔','😮','😭','😡','🥶','🔥','💀','👍','👎','👏','🙌','💪','🙏','🤝','🫡','🎮','🏆','💰','💸','🍀','🐟','🐠','🦈','🌊','⚔️','🛡️','🎯','❤️','💔','😈','🤡','👀','🤯','🥳','😴'];
        EMOJIS.forEach((em) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.textContent = em;
            b.addEventListener('click', () => {
                const pos = inputEl.selectionStart ?? inputEl.value.length;
                inputEl.value = inputEl.value.slice(0, pos) + em + inputEl.value.slice(inputEl.selectionEnd ?? pos);
                inputEl.focus();
                inputEl.setSelectionRange(pos + em.length, pos + em.length);
                updateCounter();
            });
            emojiBox.appendChild(b);
        });
        emojiBtn.addEventListener('click', (e) => { e.stopPropagation(); gifBox.hidden = true; emojiBox.hidden = !emojiBox.hidden; });
        document.addEventListener('click', (e) => {
            if (!emojiBox.hidden && !emojiBox.contains(e.target)) emojiBox.hidden = true;
        });

        /* Buscador de GIF (solo aparece si el servidor tiene la clave de Tenor) */
        let gifTimer = null;
        function renderGifs(items) {
            gifGrid.innerHTML = '';
            if (!items.length) { gifGrid.textContent = 'Sin resultados'; return; }
            items.forEach((it) => {
                const b = document.createElement('button');
                b.type = 'button';
                const im = document.createElement('img');
                im.src = it.preview;
                im.alt = '';
                im.loading = 'lazy';
                b.appendChild(im);
                b.addEventListener('click', () => {
                    send({ type: 'chat_message', cid: 'g' + Date.now(), mensaje: it.url });
                    gifBox.hidden = true;
                });
                gifGrid.appendChild(b);
            });
        }
        window.__syRenderGifs = renderGifs;
        gifBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            emojiBox.hidden = true;
            gifBox.hidden = !gifBox.hidden;
            if (!gifBox.hidden) { gifQ.focus(); send({ type: 'gif_search', q: gifQ.value.trim() }); }
        });
        gifQ.addEventListener('input', () => {
            clearTimeout(gifTimer);
            gifTimer = setTimeout(() => send({ type: 'gif_search', q: gifQ.value.trim() }), 450);
        });
        gifBox.addEventListener('click', (e) => e.stopPropagation());
        document.addEventListener('click', () => { gifBox.hidden = true; });

        // Clic en el nick -> menciona
        messagesEl.addEventListener('click', (e) => {
            const n = e.target.closest('.sy-chat-nick');
            if (!n) return;
            inputEl.value += (inputEl.value && !inputEl.value.endsWith(' ') ? ' ' : '') + '@' + n.textContent + ' ';
            inputEl.focus();
            updateCounter();
        });
    }

    setOnline(false);
    connect();
})();
