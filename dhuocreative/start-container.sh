#!/bin/bash
set -e

php artisan config:clear
php artisan config:cache

docker-php-entrypoint --config /Caddyfile --adapter caddyfile 2>&1
