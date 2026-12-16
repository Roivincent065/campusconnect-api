#!/usr/bin/env bash
set -e

PORT="${PORT:-10000}"

# Normalize APP_KEY so Render's generateValue works cleanly with Laravel's AES-256-CBC
if [ -n "${APP_KEY}" ] && [[ "${APP_KEY}" != base64:* ]] && [ "${#APP_KEY}" -ne 32 ]; then
  export APP_KEY="base64:$(php -r 'echo base64_encode(hash("sha256", getenv("APP_KEY"), true));')"
fi

# Configure Apache to listen on Render's injected PORT
sed -ri "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Cache Laravel config & routes for production
php artisan config:clear
php artisan route:clear
php artisan config:cache
php artisan route:cache

# Run database migrations automatically on boot
php artisan migrate --force

# Optional seeding if RUN_SEEDER=true
if [ "${RUN_SEEDER}" = "true" ]; then
  php artisan db:seed --force
fi

exec apache2-foreground
