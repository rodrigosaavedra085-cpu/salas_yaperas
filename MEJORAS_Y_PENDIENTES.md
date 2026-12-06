# Salas Yaperas – paquete de mejoras

## Cambios incluidos en este paquete

- Cookies de sesión con `HttpOnly`, `SameSite=Lax`, modo estricto y `Secure` bajo HTTPS.
- Regeneración del ID de sesión al iniciar sesión.
- Token CSRF en login y registro; validación del token en ambos procesos.
- Validación en servidor del correo, nickname, contraseña, roles, MMR y aceptación de mayoría de edad/términos.
- Mensaje de registro corregido para no prometer verificación de correo ni recuperación de contraseña que todavía no están implementadas.
- Token CSRF al generar una orden de recarga y al enviar el comprobante.
- Comprobantes: máximo 5 MB, comprobación de MIME real y lectura de imagen, nombre aleatorio y eliminación del archivo si falla la transacción.
- Errores de conexión PDO registrados en el log del servidor sin revelar detalles SQL al usuario.
- Docker Compose deja de usar la contraseña `root` fija y deja MySQL accesible solo dentro de la red de Docker.
- Exclusión de `.env`, secretos y `.git` del paquete distribuible.

## Antes de ejecutar

1. **Revoca y regenera inmediatamente** el token del bot de Discord y el secreto OAuth que estaban en el ZIP original. Considera comprometidas las credenciales antiguas.
2. Copia `.env.example` a `.env` y configura las claves. Para Docker, `DB_PASS` y `DB_ROOT_PASSWORD` deben coincidir. Para XAMPP ajusta `DB_HOST`, `DB_PASS` según tu instalación.
3. Copia `config/secrets.example.php` como `config/secrets.php` y coloca únicamente credenciales nuevas.
4. No subas `.env` ni `config/secrets.php` a Git.
5. Configura HTTPS antes de producción.

## Pendiente de implementar / validar (no se inventó ni se alteró)

- Verificación real de correo y recuperación de contraseña: requieren proveedor SMTP, flujo de tokens y almacenamiento/expiración en base de datos.
- Esquema SQL/migraciones: el ZIP original no incluye dump SQL ni migraciones; no se generó un esquema ficticio que pudiera romper tus tablas actuales.
- Auditoría integral de billetera, premios, reembolsos y retiros: requiere contrastar el esquema real y probar transacciones con una copia de la base de datos.
- Restricción única en base de datos para códigos de operación de Yape/Plin: debe revisarse primero si existen duplicados históricos.
- Pruebas de integración de Discord, Steam, draft y flujo económico: necesitan credenciales nuevas y una base de datos de prueba.
- Configurar límites PHP (`upload_max_filesize` y `post_max_size`) compatibles con el límite de 5 MB.

## Verificación realizada

Se comprobó la sintaxis PHP de todos los archivos PHP modificados y del proyecto completo con `php -l` cuando PHP CLI está disponible. Esto no sustituye pruebas funcionales con MySQL, Discord, Steam o Yape.
