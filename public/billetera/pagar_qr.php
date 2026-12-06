<?php
require_once '../../config/config.php';
require_once '../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])) {
    header('Location: ' . BASE_URL . '/auth/login.php');
    exit;
}

$usuario_id = $_SESSION['usuario_id'];
$recarga_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// 1. Obtener la recarga pendiente del usuario
$stmt = $pdo->prepare("SELECT * FROM recargas WHERE id = ? AND usuario_id = ?");
$stmt->execute([$recarga_id, $usuario_id]);
$recarga = $stmt->fetch();

if (!$recarga || $recarga['estado'] !== 'pendiente') {
    header('Location: recargar.php?msg=Orden%20no%20encontrada%20o%20expirada');
    exit;
}

// 2. Calcular el tiempo transcurrido (10 minutos de límite)
$tiempo_creacion = strtotime($recarga['created_at']);
$tiempo_actual = time();
$segundos_transcurridos = $tiempo_actual - $tiempo_creacion;
$tiempo_limite = 10 * 60; // 10 minutos en segundos
$segundos_restantes = $tiempo_limite - $segundos_transcurridos;

// 3. Si expiró el tiempo, actualizamos y REDIRIGIMOS ANTES de cargar HTML
if ($segundos_restantes <= 0) {
    $stmt_exp = $pdo->prepare("UPDATE recargas SET estado = 'rechazado' WHERE id = ?");
    $stmt_exp->execute([$recarga_id]);
    header('Location: recargar.php?msg=El%20tiempo%20de%20pago%20expiro');
    exit;
}

// 4. Cargamos el header HTML
require_once '../../includes/header.php';
?>

<!-- Importar Tesseract.js para el lector OCR de imágenes -->
<script src="https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js"></script>

<style>
    /* Forzar visibilidad y contraste en el Navbar */
    header span, header div, .navbar span, .navbar div, [class*="saldo"] {
        color: #ffffff !important;
        opacity: 1 !important;
    }
    header .text-muted, .navbar .text-muted {
        color: #94a3b8 !important;
    }

    .deposit-modal-card {
        background: #121824;
        border: 1px solid rgba(0, 255, 204, 0.25);
        border-radius: 24px;
        box-shadow: 0 20px 50px rgba(0, 0, 0, 0.8);
        color: #ffffff;
    }
    .method-card-active {
        background: linear-gradient(145deg, #1e293b, #0f172a);
        border: 2px solid #9d4edd;
        border-radius: 16px;
        box-shadow: 0 0 20px rgba(157, 78, 221, 0.3);
    }
    .info-box-yape {
        background: #090d16;
        border: 1px solid rgba(157, 78, 221, 0.4);
        border-radius: 12px;
    }
    .img-qr-yape {
        max-width: 240px;
        width: 100%;
        height: auto;
        border-radius: 16px;
        border: 2px solid #00ffcc;
        box-shadow: 0 0 20px rgba(0, 255, 204, 0.4);
    }
    .timer-box {
        background: rgba(255, 193, 7, 0.1);
        border: 1px solid #ffc107;
        color: #ffc107;
        border-radius: 12px;
        padding: 10px;
        font-weight: 800;
        text-align: center;
        letter-spacing: 1px;
    }
    .label-high-contrast {
        color: #00ffcc !important;
        font-size: 0.85rem;
        font-weight: 800;
    }
    .form-control-casino {
        background: #1a2232 !important;
        border: 1px solid rgba(255, 255, 255, 0.2) !important;
        color: #ffffff !important;
        border-radius: 12px !important;
        padding: 12px 16px !important;
        font-weight: 600;
    }
    .form-control-casino:focus {
        border-color: #00ffcc !important;
        box-shadow: 0 0 10px rgba(0, 255, 204, 0.4) !important;
    }
    
    /* Zona Interactiva Drag & Drop / Ctrl + V */
    .upload-drop-zone {
        background: #1a2232;
        border: 2px dashed rgba(0, 255, 204, 0.5);
        border-radius: 14px;
        padding: 25px 15px;
        text-align: center;
        cursor: pointer;
        transition: all 0.3s ease;
    }
    .upload-drop-zone:hover, .upload-drop-zone.dragover {
        border-color: #00ffcc;
        background: #121d2f;
        box-shadow: 0 0 15px rgba(0, 255, 204, 0.25);
    }
    .preview-container img {
        max-height: 140px;
        border-radius: 10px;
        border: 2px solid #00ffcc;
        box-shadow: 0 0 10px rgba(0, 255, 204, 0.3);
    }

    .btn-deposit-main {
        background: linear-gradient(135deg, #00c853, #00e676);
        border: none;
        color: #000000;
        font-weight: 900;
        font-size: 1.1rem;
        padding: 14px;
        border-radius: 14px;
        box-shadow: 0 4px 18px rgba(0, 230, 118, 0.4);
        transition: all 0.2s ease;
    }
    .btn-deposit-main:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 25px rgba(0, 230, 118, 0.6);
    }
</style>

<div class="container my-4">
    <div class="row justify-content-center">
        <div class="col-lg-5 col-md-7">
            
            <div class="card deposit-modal-card p-4">
                
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h4 class="fw-bold mb-0 text-white">Escanea para Pagar</h4>
                    <span class="badge bg-warning text-dark px-3 py-2 rounded-pill fw-bold">Orden #<?= $recarga['id'] ?></span>
                </div>

                <div class="timer-box mb-3">
                    ⏳ Tiempo restante: <span id="countdown" class="fs-5">10:00</span>
                </div>

                <div class="alert alert-success bg-success bg-opacity-25 text-white border-success text-center py-2 mb-3">
                    Monto a Transferir: <strong class="fs-4 text-success">S/ <?= number_format($recarga['monto'], 2) ?></strong>
                </div>

                <div class="method-card-active p-3 mb-4 text-center">
                    <div class="info-box-yape p-3">
                        <div class="my-2">
                            <img src="<?= BASE_URL ?>/assets/images/qr_yape.jpg" alt="QR Yape" class="img-qr-yape">
                        </div>
                        <small class="text-light d-block mt-2 opacity-75">Número de Recepción:</small>
                        <strong class="fs-4 text-warning">963988858</strong>
                        <small class="text-white d-block">Titular: <span class="text-info">Fernando Ortiz</span></small>
                    </div>
                </div>

                <form action="procesar_pago.php" method="POST" enctype="multipart/form-data">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="recarga_id" value="<?= $recarga['id'] ?>">
                    
                    <div class="mb-3">
                        <label class="form-label label-high-contrast mb-1">
                            CÓDIGO DE OPERACIÓN (YAPE / PLIN) 
                            <span id="ocr-status" class="text-info small fw-normal ms-2"></span>
                        </label>
                        <input type="text" id="codigo_operacion" name="codigo_operacion" class="form-control form-control-casino" placeholder="Ej: 8493021 o autocompletado" required>
                    </div>

                    <div class="mb-4">
                        <label class="form-label label-high-contrast mb-1">COMPROBANTE (VOUCHER FOTO)</label>
                        
                        <div id="drop-zone" class="upload-drop-zone">
                            <div id="upload-prompt">
                                <span class="fs-2 d-block mb-1">📥</span>
                                <span class="text-white fw-bold d-block small">Haz clic, arrastra tu foto o presiona <kbd class="bg-dark text-info px-1 rounded">Ctrl + V</kbd> aquí para pegar</span>
                                <span class="text-muted text-uppercase" style="font-size: 0.7rem;">JPG, PNG, WEBP (Lector OCR automático)</span>
                            </div>
                            
                            <div id="upload-preview" class="preview-container d-none">
                                <img id="preview-img" src="" alt="Vista previa del voucher" class="mb-2">
                                <p id="file-name" class="text-success small fw-bold mb-1 text-truncate px-2"></p>
                                <button type="button" id="remove-file" class="btn btn-sm btn-outline-danger py-0 px-2" style="font-size: 0.75rem;">🔄 Cambiar imagen</button>
                            </div>

                            <input type="file" id="voucher-input" name="voucher" class="d-none" accept="image/*" required>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-deposit-main w-100">
                        CONFIRMAR PAGO REALIZADO
                    </button>
                </form>

                <div class="text-center mt-3">
                    <a href="recargar.php" class="text-muted small text-decoration-none">❌ Cancelar y volver</a>
                </div>

            </div>

        </div>
    </div>
</div>

<script>
    // Temporizador de 10 minutos
    let timeLeft = <?= $segundos_restantes ?>;
    const countdownElement = document.getElementById('countdown');

    const timer = setInterval(() => {
        if (timeLeft <= 0) {
            clearInterval(timer);
            alert("El tiempo de la orden ha expirado.");
            window.location.href = 'recargar.php';
            return;
        }

        let minutes = Math.floor(timeLeft / 60);
        let seconds = timeLeft % 60;

        minutes = minutes < 10 ? '0' + minutes : minutes;
        seconds = seconds < 10 ? '0' + seconds : seconds;

        countdownElement.textContent = `${minutes}:${seconds}`;
        timeLeft--;
    }, 1000);

    const dropZone = document.getElementById('drop-zone');
    const fileInput = document.getElementById('voucher-input');
    const uploadPrompt = document.getElementById('upload-prompt');
    const uploadPreview = document.getElementById('upload-preview');
    const previewImg = document.getElementById('preview-img');
    const fileName = document.getElementById('file-name');
    const removeFileBtn = document.getElementById('remove-file');
    const codigoInput = document.getElementById('codigo_operacion');
    const ocrStatus = document.getElementById('ocr-status');

    dropZone.addEventListener('click', () => fileInput.click());

    dropZone.addEventListener('dragover', (e) => {
        e.preventDefault();
        dropZone.classList.add('dragover');
    });

    dropZone.addEventListener('dragleave', () => {
        dropZone.classList.remove('dragover');
    });

    dropZone.addEventListener('drop', (e) => {
        e.preventDefault();
        dropZone.classList.remove('dragover');
        if (e.dataTransfer.files.length > 0) {
            fileInput.files = e.dataTransfer.files;
            processImage(e.dataTransfer.files[0]);
        }
    });

    fileInput.addEventListener('change', () => {
        if (fileInput.files.length > 0) {
            processImage(fileInput.files[0]);
        }
    });

    window.addEventListener('paste', (e) => {
        const items = (e.clipboardData || e.originalEvent.clipboardData).items;
        for (let i = 0; i < items.length; i++) {
            if (items[i].type.indexOf('image') !== -1) {
                const blob = items[i].getAsFile();
                const container = new DataTransfer();
                container.items.add(blob);
                fileInput.files = container.files;
                processImage(blob);
                break;
            }
        }
    });

    // Procesar imagen y extraer texto con OCR (Tesseract.js)
    function processImage(file) {
        // Mostrar vista previa visual
        const reader = new FileReader();
        reader.onload = function(e) {
            previewImg.src = e.target.result;
            fileName.textContent = file.name || 'voucher_captura.png';
            uploadPrompt.classList.add('d-none');
            uploadPreview.classList.remove('d-none');
        }
        reader.readAsDataURL(file);

        // Iniciar Lector OCR
        ocrStatus.textContent = "🔍 Leyendo código de operación...";
        
        Tesseract.recognize(
            file,
            'spa', // Idioma español
            { 
                logger: m => console.log(m) // Opcional: ver progreso en consola
            }
        ).then(({ data: { text } }) => {
            console.log("Texto detectado:", text);
            extractOperationCode(text);
        }).catch(err => {
            console.error("Error OCR:", err);
            ocrStatus.textContent = "⚠️ No se pudo leer automáticamente";
        });
    }

    // Analizar el texto extraído usando Expresiones Regulares (Regex)
    function extractOperationCode(text) {
        // Limpiar saltos de línea
        const cleanText = text.replace(/\r?\n|\r/g, ' ');
        
        // Buscar patrones comunes en vouchers de Yape / Plin
        // Ejemplos: "Nro. de operación: 12345678", "Operación: 123456", o números de 6 a 8 dígitos sueltos
        const regexPatterns = [
            /(?:operaci[oó]n|op[ée]racion|nro|c[oó]digo|ref)[\s\.:#-]*([0-9]{5,10})/i,
            /\b([0-9]{6,8})\b/ // Números aislados de 6 a 8 dígitos típicos de transacciones
        ];

        let foundCode = null;

        for (let pattern of regexPatterns) {
            const match = cleanText.match(pattern);
            if (match && match[1]) {
                foundCode = match[1];
                break;
            }
        }

        if (foundCode) {
            codigoInput.value = foundCode;
            ocrStatus.textContent = "✨ ¡Código detectado con éxito!";
            codigoInput.classList.add('border-success');
            setTimeout(() => { ocrStatus.textContent = ""; }, 4000);
        } else {
            ocrStatus.textContent = "⚠️ Ingrésalo manualmente (No se detectó con claridad)";
        }
    }

    removeFileBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        fileInput.value = '';
        codigoInput.value = '';
        ocrStatus.textContent = '';
        uploadPrompt.classList.remove('d-none');
        uploadPreview.classList.add('d-none');
    });
</script>

<?php require_once '../../includes/footer.php'; ?>