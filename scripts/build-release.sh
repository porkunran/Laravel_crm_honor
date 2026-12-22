#!/bin/bash
# Makes release.zip on your own computer, from a clean copy, so the working folder keeps its development packages.
#   bash scripts/build-release.sh                  the last commit
#   bash scripts/build-release.sh --working-copy   also what is not committed yet, to try something out
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
BUILD="$(mktemp -d "${TMPDIR:-/tmp}/crm-release.XXXXXX")"
trap 'rm -rf "$BUILD"' EXIT

if [ "${1:-}" = "--working-copy" ]; then
    git ls-files -co --exclude-standard -z | while IFS= read -r -d '' file; do [ -f "$file" ] && printf '%s\0' "$file"; done | tar --null -T - -cf - | tar -xf - -C "$BUILD"
else
    [ -z "$(git status --porcelain)" ] || { echo "There are changes that are not committed. Commit them, or use --working-copy." >&2; exit 1; }
    git archive HEAD | tar -xf - -C "$BUILD"
fi

cd "$BUILD"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet
npm ci --silent --no-audit --no-fund
npm run build --silent >/dev/null
rm -f public/hot bootstrap/cache/*.php "$ROOT/release.zip"
zip -qr "$ROOT/release.zip" app config database lang public resources routes scripts vendor bootstrap/app.php bootstrap/providers.php artisan composer.json composer.lock .env.example \
    -x 'scripts/speed.php' 'scripts/build-release.sh' 'database/seeders/LoadSeeder.php'
# The empty folders the CRM needs, without local logs and files.
find storage bootstrap/cache -name .gitignore | zip -q "$ROOT/release.zip" -@
echo "release.zip is ready: $(du -h "$ROOT/release.zip" | cut -f1)"
