#!/bin/bash
# Run on the server after a new release was uploaded and extracted, and after every change to .env.
#   PHP=/opt/cpanel/ea-php83/root/usr/bin/php bash scripts/release.sh
# Closes the CRM for a moment, makes a backup, updates the database and opens it again.
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/common.sh"
cd "$ROOT"
umask 022 # The web server may run as another user than cron.

"$PHP" -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);' || fail "PHP 8.3 is needed, but $PHP is $("$PHP" -r 'echo PHP_VERSION;'). Set PHP=/path/to/php8.3"
[ -n "$(env_value APP_KEY)" ] || fail "APP_KEY is empty in .env"

# Made for the previous release.
rm -f bootstrap/cache/*.php
"$PHP" artisan down --retry=60 >/dev/null
bash scripts/backup.sh
"$PHP" artisan migrate --force
"$PHP" artisan db:seed --force
"$PHP" artisan optimize
"$PHP" artisan queue:restart
"$PHP" artisan up
