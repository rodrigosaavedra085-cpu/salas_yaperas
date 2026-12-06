/* public/assets/js/perfil.js — pestañas por juego, "ver más" y contadores del perfil */
(function () {
    'use strict';
    var root = document.getElementById('pf');
    if (!root) return;

    /* burbujas del hero */
    var box = document.getElementById('pf-bubbles');
    if (box) {
        for (var i = 0; i < 12; i++) {
            var b = document.createElement('span');
            b.style.setProperty('--s', (5 + Math.random() * 16).toFixed(1) + 'px');
            b.style.setProperty('--x', (Math.random() * 100).toFixed(1) + '%');
            b.style.setProperty('--d', (8 + Math.random() * 9).toFixed(1) + 's');
            b.style.setProperty('--delay', (-Math.random() * 14).toFixed(1) + 's');
            b.style.setProperty('--sway', (Math.random() * 30 - 15).toFixed(0) + 'px');
            box.appendChild(b);
        }
    }

    /* contadores */
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    function contar(scope) {
        if (reduce) return;
        scope.querySelectorAll('[data-count]').forEach(function (el) {
            var fin = parseInt(el.dataset.count, 10) || 0;
            if (fin === 0) return;
            var t0 = null;
            function paso(t) {
                if (t0 === null) t0 = t;
                var p = Math.min(1, (t - t0) / 800);
                el.textContent = Math.round(fin * (1 - Math.pow(1 - p, 3)));
                if (p < 1) requestAnimationFrame(paso);
            }
            el.textContent = '0';
            requestAnimationFrame(paso);
        });
    }

    /* pestañas */
    var tabs = Array.prototype.slice.call(root.querySelectorAll('.pf-tab'));
    var paneles = {};
    root.querySelectorAll('.pf-panel').forEach(function (p) { paneles[p.id.replace('panel-', '')] = p; });

    function activar(nombre, foco) {
        if (!paneles[nombre]) return;
        tabs.forEach(function (t) {
            var on = t.dataset.tab === nombre;
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            t.tabIndex = on ? 0 : -1;
            if (on && foco) t.focus();
        });
        Object.keys(paneles).forEach(function (k) { paneles[k].hidden = k !== nombre; });
        contar(paneles[nombre]);
        try { localStorage.setItem('pf_tab', nombre); } catch (e) {}
    }
    tabs.forEach(function (t, i) {
        t.addEventListener('click', function () { activar(t.dataset.tab); });
        t.addEventListener('keydown', function (e) {
            var d = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
            if (!d) return;
            e.preventDefault();
            activar(tabs[(i + d + tabs.length) % tabs.length].dataset.tab, true);
        });
    });

    var inicial = root.dataset.tab;
    try {
        var g = localStorage.getItem('pf_tab');
        if (g && paneles[g]) inicial = g;
    } catch (e) {}
    activar(inicial);

    /* ver más partidas */
    root.querySelectorAll('[data-more]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var lista = btn.closest('.pf-hist').querySelectorAll('[data-extra][hidden]');
            for (var i = 0; i < 8 && i < lista.length; i++) lista[i].hidden = false;
            if (lista.length <= 8) btn.remove();
        });
    });
})();
