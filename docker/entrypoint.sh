#!/bin/sh
set -e

# Fix permissions for mounted volumes
chown -R www-data:www-data /var/www/html/storage /var/www/html/database
chmod -R 775 /var/www/html/storage /var/www/html/database

# Run migrations
cd /var/www/html
php artisan migrate --force --no-interaction 2>/dev/null || true

exec "$@"
