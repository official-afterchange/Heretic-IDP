#!/bin/bash
# Runs before Apache on every start (Apache PHP egg).
set -e
cd /home/container
php bin/migrate.php --wait
php bin/generate-keys.php --if-missing

# Purge expired tokens / joins every hour.
( while sleep 3600; do php bin/cleanup.php || true; done ) &
