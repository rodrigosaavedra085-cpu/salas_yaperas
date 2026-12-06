/* public/assets/js/registro.js
   Lógica del registro por pasos ("Descenso al arrecife"). */
(function () {
    'use strict';

    var root = document.getElementById('reg');
    if (!root) return;
    root.classList.remove('nojs');

    var form = document.getElementById('form-registro');
    var steps = {};
    form.querySelectorAll('.step').forEach(function (s) { steps[s.dataset.step] = s; });

    var DEPTHS = {
        juegos:    { m: '0 m',   n: 'Superficie' },
        identidad: { m: '20 m',  n: 'Aguas medias' },
        perfil:    { m: '60 m',  n: 'Arrecife' },
        acceso:    { m: '100 m', n: 'El fondo' }
    };
    var GAME_NAMES = { dota2: 'Dota 2', csgo: 'Counter-Strike 2', l4d2: 'Left 4 Dead 2', otros: 'Otros juegos' };

    var $ = function (sel, ctx) { return (ctx || form).querySelector(sel); };
    var $$ = function (sel, ctx) { return Array.prototype.slice.call((ctx || form).querySelectorAll(sel)); };

    var nick = $('[name=nickname]'), email = $('[name=email]');
    var cNick = document.getElementById('carnet-nick'), cAv = document.getElementById('carnet-avatar');
    var cGames = document.getElementById('carnet-games'), cRoles = document.getElementById('carnet-roles');
    var cSub = document.getElementById('carnet-sub');
    var lastInitial = null;

    var current = root.dataset.start || 'juegos';
    var talkTimer;

    /* ---------- burbujas ---------- */
    (function bubbles() {
        var box = document.getElementById('reg-bubbles');
        if (!box) return;
        for (var i = 0; i < 16; i++) {
            var b = document.createElement('span');
            var s = 6 + Math.random() * 20;
            b.style.setProperty('--s', s.toFixed(1) + 'px');
            b.style.setProperty('--x', (Math.random() * 100).toFixed(1) + '%');
            b.style.setProperty('--d', (9 + Math.random() * 12).toFixed(1) + 's');
            b.style.setProperty('--delay', (-Math.random() * 18).toFixed(1) + 's');
            b.style.setProperty('--sway', ((Math.random() * 40) - 20).toFixed(0) + 'px');
            box.appendChild(b);
        }
    })();

    /* ---------- estado ---------- */
    function juegosElegidos() {
        return $$('.gcheck:checked').map(function (c) { return c.value; });
    }
    function activos() {
        var j = juegosElegidos();
        var list = ['juegos', 'identidad'];
        if (j.indexOf('dota2') > -1 || j.indexOf('csgo') > -1) list.push('perfil');
        list.push('acceso');
        return list;
    }

    /* ---------- guía ---------- */
    var bubble = document.getElementById('guide-bubble');
    var bubbleP = bubble.querySelector('p');
    var shark = document.getElementById('guide-shark');
    function say(html) {
        if (bubbleP.innerHTML === html) return;
        bubbleP.innerHTML = html;
        bubble.classList.remove('swap'); void bubble.offsetWidth; bubble.classList.add('swap');
        shark.classList.remove('talk'); void shark.offsetWidth; shark.classList.add('talk');
        clearTimeout(talkTimer);
        talkTimer = setTimeout(function () { shark.classList.remove('talk'); }, 1100);
    }
    function esc(t) {
        return String(t).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    var GAME_LINES = {
        dota2: 'Dota 2… huelo <strong>Captains Mode</strong> y mucha tensión en el draft.',
        csgo:  'Counter-Strike 2. Mano firme y <strong>buen aim</strong>, me gusta.',
        l4d2:  'Left 4 Dead 2: cuidado con el <strong>Tank</strong>, ¡y no me dispares!',
        otros: 'Variedad, qué bien. Cuéntanos tus juegos más adelante en tu perfil.'
    };
    function sayStep(name) {
        if (name === 'juegos') {
            var j = juegosElegidos();
            say(j.length ? GAME_LINES[j[j.length - 1]] : '¡Eh, nuevo por aquí! Soy <strong>Tiburoncín</strong>. Antes de sumergirnos: ¿qué juego te trajo a La Pecera?');
        } else if (name === 'identidad') {
            var n = $('[name=nickname]').value.trim();
            say(n.length >= 3
                ? '“<strong>' + esc(n) + '</strong>”… suena a alguien que va a ganar salas.'
                : 'Elige bien tu <strong>nickname</strong>: será tu nombre en cada sala y no lo podrás cambiar así nomás.');
        } else if (name === 'perfil') {
            var jj = juegosElegidos();
            if (jj.indexOf('dota2') > -1 && jj.indexOf('csgo') > -1) say('Veo que juegas de todo. Cuéntame cómo juegas en cada uno para armar mejores equipos.');
            else if (jj.indexOf('dota2') > -1) say('Dime tus roles y tu MMR. Así los capitanes sabrán a quién elegir primero en el draft.');
            else say('Tu rango y tu rol me ayudan a que no te toque un equipo desbalanceado.');
        } else {
            say('Último tramo. Tu contraseña es la <strong>llave de tu billetera</strong>, hazla fuerte.');
        }
    }

    /* ---------- progreso ---------- */
    var track = document.getElementById('depth-fill');
    var diver = document.getElementById('depth-diver');
    var marks = document.getElementById('depth-marks');
    function renderDepth() {
        var list = activos();
        var idx = Math.max(0, list.indexOf(current));
        var pct = list.length > 1 ? (idx / (list.length - 1)) * 100 : 100;
        var html = '';
        list.forEach(function (n, i) {
            var cls = i < idx ? 'on' : (i === idx ? 'on now' : '');
            html += '<li class="' + cls + '"><b>' + DEPTHS[n].m + '</b><span>' + DEPTHS[n].n + '</span></li>';
        });
        marks.innerHTML = html;
        track.style.width = pct + '%';
        diver.style.left = pct + '%';
    }

    /* ---------- navegación ---------- */
    var btnBack = document.getElementById('btn-back');
    var btnNext = document.getElementById('btn-next');
    var btnGo = document.getElementById('btn-go');
    var card = document.getElementById('reg-card');

    function show(name, back) {
        Object.keys(steps).forEach(function (k) { steps[k].classList.remove('active', 'back'); });
        current = name;
        var el = steps[name];
        el.classList.add('active');
        if (back) el.classList.add('back');
        var list = activos();
        var idx = list.indexOf(name);
        var last = idx === list.length - 1;
        btnBack.hidden = idx === 0;
        btnNext.hidden = last;
        btnGo.hidden = !last;
        renderDepth();
        sayStep(name);
        var top = card.getBoundingClientRect().top;
        if (top < 0) card.scrollIntoView({ behavior: 'smooth', block: 'start' });
        var first = el.querySelector('input:not([type=checkbox]):not([type=radio]):not([type=hidden])');
        if (first && name !== 'juegos' && window.matchMedia('(min-width: 768px)').matches) {
            setTimeout(function () { first.focus({ preventScroll: true }); }, 350);
        }
    }
    function next() {
        if (!validar(current)) return;
        var list = activos();
        var i = list.indexOf(current);
        if (i < list.length - 1) show(list[i + 1], false);
    }
    function prev() {
        var list = activos();
        var i = list.indexOf(current);
        if (i > 0) show(list[i - 1], true);
    }
    btnNext.addEventListener('click', next);
    btnBack.addEventListener('click', prev);
    form.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.type !== 'checkbox' && e.target.type !== 'radio') {
            var list = activos();
            if (current !== list[list.length - 1]) { e.preventDefault(); next(); }
        }
    });

    /* ---------- validación ---------- */
    function setMsg(id, text, ok) {
        var m = document.getElementById(id);
        if (!m) return;
        m.textContent = text || '';
        m.classList.toggle('ok', !!ok);
    }
    function mark(input, state) {
        input.classList.toggle('bad', state === 'bad');
        input.classList.toggle('good', state === 'good');
    }
    function fail(msgId, text, el) {
        setMsg(msgId, text);
        if (el) mark(el, 'bad');
        var s = steps[current];
        s.classList.remove('shake'); void s.offsetWidth; s.classList.add('shake');
        if (el && el.focus) el.focus({ preventScroll: true });
        say('Uy… ' + esc(text));
        return false;
    }

    var EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

    function validar(name) {
        var el;
        if (name === 'juegos') {
            if (!juegosElegidos().length) return fail('msg-juegos', 'Elige al menos un juego para continuar.');
            setMsg('msg-juegos', '');
        }
        if (name === 'identidad') {
            el = $('[name=email]');
            if (!EMAIL_RE.test(el.value.trim()) || el.value.length > 120) return fail('msg-email', 'Ingresa un correo electrónico válido.', el);
            mark(el, 'good'); setMsg('msg-email', '');
            el = $('[name=nickname]');
            var n = el.value.replace(/\s+/g, ' ').trim();
            if (n.length < 3 || n.length > 30) return fail('msg-nick', 'El nickname debe tener entre 3 y 30 caracteres.', el);
            mark(el, 'good'); setMsg('msg-nick', '');
        }
        if (name === 'perfil') {
            var j = juegosElegidos();
            if (j.indexOf('dota2') > -1) {
                var r = $$('.role-checkbox:checked').length;
                if (r < 1 || r > 3) return fail('msg-roles', 'Elige entre 1 y 3 roles para Dota 2.');
                setMsg('msg-roles', '');
                var bad = ['mmr_core', 'mmr_support'].filter(function (nm) {
                    var v = parseInt($('[name=' + nm + ']').value || '0', 10);
                    return isNaN(v) || v < 0 || v > 15000;
                })[0];
                if (bad) return fail('msg-mmr', 'El MMR debe estar entre 0 y 15000.', $('[name=' + bad + ']'));
                setMsg('msg-mmr', '');
            }
            if (j.indexOf('csgo') > -1) {
                if (!$('[name=csgo_rango]:checked')) return fail('msg-cs-rango', 'Selecciona tu rango o nivel.');
                setMsg('msg-cs-rango', '');
                if (!$('[name=csgo_rol]:checked')) return fail('msg-cs-rol', 'Selecciona tu rol principal.');
                setMsg('msg-cs-rol', '');
            }
        }
        if (name === 'acceso') {
            var p = $('[name=password]'), c = $('[name=confirm_password]'), t = $('#terms');
            if (p.value.length < 8) return fail('msg-pass', 'La contraseña debe tener al menos 8 caracteres.', p);
            setMsg('msg-pass', '');
            if (p.value !== c.value) return fail('msg-pass2', 'Las contraseñas no coinciden.', c);
            setMsg('msg-pass2', '');
            if (!t.checked) {
                $('.terms').classList.add('bad');
                return fail('msg-terms', 'Debes confirmar que eres mayor de 18 años y aceptar los términos.');
            }
            setMsg('msg-terms', '');
        }
        return true;
    }

    form.addEventListener('submit', function (e) {
        var list = activos();
        var saved = current;
        for (var i = 0; i < list.length; i++) {
            current = list[i];
            if (!validar(list[i])) {
                e.preventDefault();
                if (saved !== list[i]) show(list[i], true);
                return;
            }
        }
        current = saved;
        btnGo.disabled = true;
        btnGo.textContent = 'Zambulléndote…';
    });

    /* ---------- juegos ---------- */
    $$('.gcheck').forEach(function (c) {
        c.addEventListener('change', function () {
            setMsg('msg-juegos', '');
            if (c.checked) say(GAME_LINES[c.value]);
            else if (!juegosElegidos().length) sayStep('juegos');
            renderDepth();
            sync();
        });
    });

    /* ---------- roles (máx. 3) ---------- */
    var roleBoxes = $$('.role-checkbox');
    function limitarRoles() {
        var n = $$('.role-checkbox:checked').length;
        roleBoxes.forEach(function (b) { if (!b.checked) b.disabled = n >= 3; });
        setMsg('msg-roles', n >= 3 ? 'Máximo de 3 roles alcanzado.' : '', n >= 3);
    }
    roleBoxes.forEach(function (b) { b.addEventListener('change', function () { limitarRoles(); sync(); }); });
    limitarRoles();

    /* ---------- MMR → medalla aproximada ---------- */
    var MEDALS = [[5420, 'Immortal'], [4620, 'Divine'], [3850, 'Ancient'], [3080, 'Legend'], [2310, 'Archon'], [1540, 'Crusader'], [770, 'Guardian'], [1, 'Herald']];
    function medalla(v) {
        v = parseInt(v || '0', 10);
        if (!v || v < 1) return '';
        for (var i = 0; i < MEDALS.length; i++) if (v >= MEDALS[i][0]) return '≈ ' + MEDALS[i][1];
        return '';
    }
    ['mmr_core', 'mmr_support'].forEach(function (nm) {
        var inp = $('[name=' + nm + ']');
        var tag = document.getElementById('tag-' + nm);
        var upd = function () { tag.textContent = medalla(inp.value); sync(); };
        inp.addEventListener('input', upd);
        upd();
    });

    /* ---------- contraseña ---------- */
    var pass = $('[name=password]'), pass2 = $('[name=confirm_password]');
    var meter = document.getElementById('strength'), meterTxt = document.getElementById('strength-txt');
    var LVL = ['Escribe una contraseña', 'Muy débil', 'Se puede mejorar', 'Buena', 'Fuerte como un gran blanco'];
    function nivel(p) {
        if (!p) return 0;
        var s = 0;
        if (p.length >= 8) s++;
        if (/[a-z]/.test(p) && /[A-Z]/.test(p)) s++;
        if (/\d/.test(p) && /[^A-Za-z0-9]/.test(p)) s++;
        if (p.length >= 12) s++;
        return Math.max(1, s);
    }
    function actualizarPass() {
        var l = nivel(pass.value);
        meter.dataset.lvl = l;
        meterTxt.textContent = LVL[l];
        if (pass2.value) {
            var ok = pass.value === pass2.value;
            setMsg('msg-pass2', ok ? 'Coinciden ✓' : 'Aún no coinciden', ok);
            mark(pass2, ok ? 'good' : 'bad');
        }
        if (current === 'acceso' && pass.value) {
            say(l >= 4 ? 'Eso sí es una <strong>aleta de acero</strong>. Nadie te la quita.'
                : l === 3 ? 'Buena. Si le sumas más largo, queda blindada.'
                : 'Mezcla mayúsculas, números y símbolos para que no te la pesquen.');
        }
    }
    pass.addEventListener('input', function () { mark(pass, ''); setMsg('msg-pass', ''); actualizarPass(); });
    pass2.addEventListener('input', function () { actualizarPass(); });
    $$('.eye').forEach(function (b) {
        b.addEventListener('click', function () {
            var inp = document.getElementById(b.dataset.for);
            var show = inp.type === 'password';
            inp.type = show ? 'text' : 'password';
            b.innerHTML = show ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
            b.setAttribute('aria-label', show ? 'Ocultar contraseña' : 'Mostrar contraseña');
        });
    });
    $('#terms').addEventListener('change', function () {
        $('.terms').classList.remove('bad'); setMsg('msg-terms', '');
        if (this.checked) say('Perfecto. Un clic más y <strong>entras al arrecife</strong>.');
    });

    /* ---------- campos de identidad ---------- */
    nick.addEventListener('input', function () {
        mark(nick, ''); setMsg('msg-nick', '');
        var n = nick.value.trim();
        if (n.length >= 3) say('“<strong>' + esc(n) + '</strong>”… suena a alguien que va a ganar salas.');
        sync(true);
    });
    email.addEventListener('input', function () { mark(email, ''); setMsg('msg-email', ''); });
    [$('[name=mmr_core]'), $('[name=mmr_support]')].forEach(function (i) { i.addEventListener('input', function () { setMsg('msg-mmr', ''); }); });
    $$('[name=csgo_rango],[name=csgo_rol]').forEach(function (r) {
        r.addEventListener('change', function () { setMsg('msg-cs-rango', ''); setMsg('msg-cs-rol', ''); sync(); });
    });

    /* ---------- carnet en vivo ---------- */
    function sync(popAvatar) {
        var n = nick.value.replace(/\s+/g, ' ').trim();
        cNick.textContent = n || 'Sin nombre aún';
        cNick.classList.toggle('vacio', !n);
        var ini = n ? n.charAt(0).toUpperCase() : '🦈';
        if (ini !== lastInitial) {
            cAv.textContent = ini; lastInitial = ini;
            cAv.classList.remove('pop'); void cAv.offsetWidth; cAv.classList.add('pop');
        }
        var js = juegosElegidos();
        document.getElementById('seccion-dota').hidden = js.indexOf('dota2') < 0;
        document.getElementById('seccion-csgo').hidden = js.indexOf('csgo') < 0;
        cGames.innerHTML = js.map(function (g) {
            var logo = form.querySelector('.gwrap [value="' + g + '"]').dataset.logo;
            return '<span class="chip">' + (logo ? '<img src="' + esc(logo) + '" alt="">' : '🎮') + esc(GAME_NAMES[g]) + '</span>';
        }).join('');
        var rhtml = '';
        if (js.indexOf('dota2') > -1) {
            $$('.role-checkbox:checked').forEach(function (r) { rhtml += '<span class="chip role">' + esc(r.value) + '</span>'; });
            var mc = parseInt($('[name=mmr_core]').value || '0', 10);
            if (mc > 0) rhtml += '<span class="chip mmr">Core ' + mc + '</span>';
            var ms = parseInt($('[name=mmr_support]').value || '0', 10);
            if (ms > 0) rhtml += '<span class="chip mmr">Sup ' + ms + '</span>';
        }
        if (js.indexOf('csgo') > -1) {
            var rg = $('[name=csgo_rol]:checked');
            if (rg) rhtml += '<span class="chip role">' + esc(rg.value) + '</span>';
        }
        cRoles.innerHTML = rhtml;
        var nj = js.length;
        cSub.textContent = nj ? (nj + (nj === 1 ? ' juego' : ' juegos') + ' · Recién llegado') : 'Recién llegado';
    }
    sync();

    /* ---------- arranque ---------- */
    if (!steps[current] || activos().indexOf(current) < 0) current = 'juegos';
    show(current, false);
    if (root.dataset.hasError === '1') {
        // mantiene el mensaje del servidor en la guía
        say('Algo salió mal con el registro. Revisa este paso y vuelve a intentarlo.');
    }
})();
