#!/bin/sh
set -e

cd /var/www/html

php bin/migrate.php --wait
php bin/generate-keys.php --if-missing

# Volumes may be created root-owned; Apache runs as www-data.
chown -R www-data:www-data storage

exec "$@"
