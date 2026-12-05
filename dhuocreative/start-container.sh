#!/bin/bash
set -e

echo "APP_KEY status: ${APP_KEY:+TERISI}"
echo "APP_KEY length: ${#APP_KEY}"

php artisan config:clear
php artisan config:cache

docker-php-entrypoint --config /Caddyfile --adapter caddyfile 2>&1