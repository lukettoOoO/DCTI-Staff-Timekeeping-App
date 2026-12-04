#!/usr/bin/env bash
# Optional Helper: Fix permissions and enable app in Nextcloud
set -e

APP_ID="dctistafftimekeepingapp"

echo "1. Setting web user ownership (UID 33 / www-data) and safe permissions..."
chown -R 33:33 . 2>/dev/null || chown -R www-data:www-data . 2>/dev/null || true
# Apply least-privilege permissions: traversable directories (755), non-executable files (644),
# and executable bit restricted solely to helper shell scripts under scripts/.
find . -type d -exec chmod 755 {} +
find . -type f -exec chmod 644 {} +
chmod 755 scripts/*.sh 2>/dev/null || true

echo "2. Enabling application via OCC..."
if docker ps --format '{{.Names}}' 2>/dev/null | grep -q "nextcloud-aio-nextcloud"; then
    docker exec --user www-data nextcloud-aio-nextcloud php occ app:enable "${APP_ID}"
    docker exec --user www-data nextcloud-aio-nextcloud php occ app:update "${APP_ID}"
elif [ -f "/var/www/nextcloud/occ" ]; then
    sudo -u www-data php /var/www/nextcloud/occ app:enable "${APP_ID}"
    sudo -u www-data php /var/www/nextcloud/occ app:update "${APP_ID}"
else
    echo "Run manually: <occ_command> app:enable ${APP_ID}"
fi

echo "Done. Application is active."
