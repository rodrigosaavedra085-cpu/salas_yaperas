// public/assets/js/user-menu.js
// Abre y cierra el menú desplegable del usuario.
(function () {
    var menu = document.getElementById('userMenu');
    var btn  = document.getElementById('userMenuBtn');
    if (!menu || !btn) return;

    btn.addEventListener('click', function (e) {
        e.stopPropagation();
        var abierto = menu.classList.toggle('open');
        btn.setAttribute('aria-expanded', abierto);
    });

    // Cerrar al hacer clic fuera del menú
    document.addEventListener('click', function (e) {
        if (!menu.contains(e.target)) {
            menu.classList.remove('open');
            btn.setAttribute('aria-expanded', 'false');
        }
    });

    // Cerrar con la tecla Escape
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            menu.classList.remove('open');
            btn.setAttribute('aria-expanded', 'false');
        }
    });
})();
