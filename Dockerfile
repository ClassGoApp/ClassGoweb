# syntax=docker/dockerfile:1
# ClassGo - imagen de desarrollo local (PHP 8.3 + Apache)
# El código se monta por bind mount desde docker-compose; la imagen solo trae el runtime.
FROM php:8.3-apache

ARG UID=1000
ARG GID=1000

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/tmp/composer \
    COMPOSER_MEMORY_LIMIT=-1

# Dependencias del sistema (sin SSH ni Node: Node corre en su propio servicio)
RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        zip \
        curl \
        libpng-dev \
        libjpeg-dev \
        libfreetype6-dev \
        libonig-dev \
        libxml2-dev \
        libzip-dev \
        libicu-dev \
        libsqlite3-dev \
    && rm -rf /var/lib/apt/lists/*

# Extensiones PHP requeridas por Laravel, PHPUnit (sqlite) y paquetes del proyecto
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        pdo pdo_mysql pdo_sqlite mbstring exif pcntl bcmath gd zip intl opcache

# Composer
COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer

# Apache: mod_rewrite + mod_headers + vhost de Laravel + ServerName para evitar warnings
RUN a2enmod rewrite headers \
    && echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername
COPY apache.conf /etc/apache2/sites-available/000-default.conf

# Configuración PHP de desarrollo (el php.ini de la raíz es de cPanel y no se usa)
COPY docker/php/local.ini /usr/local/etc/php/conf.d/zz-classgo.ini

# www-data con el mismo UID/GID que el usuario del host (evita problemas de permisos en Linux)
RUN groupmod -o -g "${GID}" www-data && usermod -o -u "${UID}" -g "${GID}" www-data

# Entrypoint (se normaliza CRLF por si el repo se clonó en Windows)
COPY docker/entrypoint.sh /usr/local/bin/classgo-entrypoint
RUN sed -i 's/\r$//' /usr/local/bin/classgo-entrypoint && chmod +x /usr/local/bin/classgo-entrypoint

WORKDIR /var/www/html
EXPOSE 80

ENTRYPOINT ["classgo-entrypoint"]
CMD ["apache2-foreground"]
