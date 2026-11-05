FROM php:8.2-apache

# Instalar extensiones necesarias de PDO y MySQL
RUN docker-php-ext-install pdo pdo_mysql

# Habilitar mod_rewrite de Apache para URLs limpias y redirecciones
RUN a2enmod rewrite

# Copiar nuestra configuración personalizada de Apache
COPY 000-default.conf /etc/apache2/sites-available/000-default.conf

# Copiar el código del proyecto al contenedor
COPY . /var/www/html/

# Configurar permisos para la carpeta de almacenamiento de uploads
RUN chown -R www-data:www-data /var/www/html