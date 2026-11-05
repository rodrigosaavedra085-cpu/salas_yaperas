// public/assets/js/main.js

document.addEventListener("DOMContentLoaded", function() {
    console.log("Salas Yaperas - JS cargado correctamente 🎮");

    // Ejemplo de confirmación genérica para botones de peligro o acciones importantes
    const botonesConfirmar = document.querySelectorAll('.confirmar-accion');
    botonesConfirmar.forEach(boton => {
        boton.addEventListener('click', function(e) {
            if (!confirm("¿Estás seguro de realizar esta acción?")) {
                e.preventDefault();
            }
        });
    });
});