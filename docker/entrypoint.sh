#!/usr/bin/env bash
set -e
cd /var/www/html

# Primera vez: aún no existe Laravel, el contenedor espera a que se instale.
if [ ! -f artisan ]; then
  echo "[app] Laravel todavía no está instalado. Esperando..."
  exec tail -f /dev/null
fi

if [ ! -d vendor ]; then
  composer install --no-interaction --prefer-dist
fi

exec php artisan serve --host=0.0.0.0 --port=8000
