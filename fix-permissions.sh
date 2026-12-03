#!/usr/bin/env bash
#
# Reset Snipe-IT file permissions the correct way.
#
# A blanket "find storage -type f -exec chmod 664" sets the OAuth key files to
# 664, which league/oauth2-server rejects ("Key file permissions are not
# correct, recommend changing to 600 or 660"), breaking the API and the
# dashboard widgets. This script does the normal reset AND fixes the keys.
#
# Run as root:
#   sudo bash fix-permissions.sh
#   sudo bash fix-permissions.sh /var/www/html/snipeit www-data
#
set -euo pipefail

APP_DIR="${1:-/var/www/html/snipeit}"
WEB_USER="${2:-www-data}"

if [ ! -d "$APP_DIR" ]; then
    echo "App directory not found: $APP_DIR" >&2
    exit 1
fi

cd "$APP_DIR"

echo "Resetting permissions in $APP_DIR (owner: $WEB_USER)..."

# Ownership
chown -R "$WEB_USER:$WEB_USER" storage bootstrap/cache

# Directories 775, files 664
find storage bootstrap/cache -type d -exec chmod 775 {} \;
find storage bootstrap/cache -type f -exec chmod 664 {} \;

# OAuth keys must be stricter, or Passport / league-oauth2 throws.
for key in storage/oauth-private.key storage/oauth-public.key; do
    if [ -f "$key" ]; then
        chown "$WEB_USER:$WEB_USER" "$key"
        chmod 600 "$key"
        echo "  fixed $key -> 600"
    fi
done

echo "Done. storage & bootstrap/cache = 775/664, OAuth keys = 600."
