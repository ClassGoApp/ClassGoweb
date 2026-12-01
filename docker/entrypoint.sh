#!/bin/bash
# Entrypoint común para app (Apache), queue y scheduler.
# NO ejecuta migraciones ni seeders.
set -e
cd /var/www/html

# Estructura mínima de storage (el volumen nombrado arranca vacío)
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions \
         storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache vendor 2>/dev/null || true
chmod -R ug+rwX storage bootstrap/cache 2>/dev/null || true

if [ "${INSTALL_DEPS:-false}" = "true" ]; then
    # Solo el servicio "app" instala dependencias PHP (vendor vive en un volumen nombrado)
    if [ ! -f vendor/autoload.php ]; then
        echo "[classgo] vendor/ vacío: ejecutando composer install..."
        runuser -u www-data -- composer install --no-interaction --prefer-dist --optimize-autoloader
    fi
else
    # queue/scheduler esperan a que app termine composer install
    echo "[classgo] esperando vendor/autoload.php..."
    for _ in $(seq 1 120); do
        [ -f vendor/autoload.php ] && break
        sleep 3
    done
    [ -f vendor/autoload.php ] || { echo "[classgo] vendor/autoload.php no apareció"; exit 1; }
fi

# Apache arranca como root (sus workers bajan a www-data); el resto corre como www-data
if [ "$1" = "apache2-foreground" ]; then
    exec "$@"
fi
exec runuser -u www-data -- "$@"
