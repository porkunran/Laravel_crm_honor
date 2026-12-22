#!/bin/bash
# Saves the database and the uploaded files. Run every night by cron; says nothing unless it fails.
#   bash scripts/backup.sh
# Goes to storage/backups, or to BACKUP_PATH from .env. Copies older than 14 days are deleted, but only after a new one worked.
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/common.sh"

KEEP_DAYS=14
mkdir -p "$BACKUPS"
NAME="$(date +%Y-%m-%d_%H%M%S)"
PARTIAL="$BACKUPS/.partial-$NAME-$$"
trap 'rm -rf "$PARTIAL" "${CREDENTIALS:-}"' EXIT
mkdir "$PARTIAL"
write_credentials

# Some client versions need this one, others do not know it.
OPTIONS=(--single-transaction --quick --no-tablespaces --default-character-set=utf8mb4 --hex-blob)
if "$MYSQLDUMP" --help 2>/dev/null | grep -q -- '--set-gtid-purged'; then OPTIONS+=(--set-gtid-purged=OFF); fi

# Sign-in sessions and the cache are left empty: they are large and useless in a backup.
EMPTY=(sessions cache cache_locks)
IGNORE=()
for table in "${EMPTY[@]}"; do IGNORE+=("--ignore-table=$DATABASE.$table"); done
# Before the first installation these tables are not there yet.
FOUND="$("$MYSQL" --defaults-extra-file="$CREDENTIALS" -N -e "show tables like 'sessions'" "$DATABASE")"

{
    "$MYSQLDUMP" --defaults-extra-file="$CREDENTIALS" "${OPTIONS[@]}" "${IGNORE[@]}" "$DATABASE"
    if [ -n "$FOUND" ]; then "$MYSQLDUMP" --defaults-extra-file="$CREDENTIALS" "${OPTIONS[@]}" --no-data "$DATABASE" "${EMPTY[@]}"; fi
} | gzip > "$PARTIAL/database.sql.gz"
[ "$(gzip -dc "$PARTIAL/database.sql.gz" | grep -c '^-- Dump completed')" = "$([ -n "$FOUND" ] && echo 2 || echo 1)" ] || fail "The copy of the database is not complete"

# After the database, so every file the database knows of is in here.
tar -czf "$PARTIAL/files.tar.gz" --exclude='app/private/livewire-tmp' -C "$ROOT/storage" app
(cd "$PARTIAL" && checksum database.sql.gz files.tar.gz > checksums.txt)

mv "$PARTIAL" "$BACKUPS/$NAME"
printf '%s %s\n' "$(date +%s)" "$(du -sk "$BACKUPS/$NAME" | cut -f1)" > "$ROOT/storage/framework/last-backup"

find "$BACKUPS" -mindepth 1 -maxdepth 1 -type d -name '20[0-9][0-9]-[0-9][0-9]-[0-9][0-9]_*' -mtime +"$KEEP_DAYS" -exec rm -rf {} +
find "$BACKUPS" -mindepth 1 -maxdepth 1 -type d -name '.partial-*' -mtime +1 -exec rm -rf {} +
