        </main> <!-- Fin del container principal -->
    </div> <!-- Fin de .main-content-area -->

    <footer class="bg-black text-center text-muted py-3 border-top border-secondary">
        <div class="container">
            <p class="mb-0">&copy; <?= date('Y') ?> 🎮 <strong>La Pecera</strong> | Todos los derechos reservados.</p>
        </div>
    </footer>

</div> <!-- Fin de .main-wrapper -->
</div> <!-- Fin de .app-layout -->

<!-- Bootstrap 5.3 JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>

<!-- Chat en vivo (todas las páginas) -->
<?php require_once __DIR__ . '/chat_panel.php'; ?>

<!-- Scripts del proyecto -->
<script src="<?= BASE_URL ?>/assets/js/user-menu.js"></script>
<script src="<?= BASE_URL ?>/assets/js/main.js"></script>
</body>
</html>