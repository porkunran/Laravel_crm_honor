#!/bin/bash
# Exports the local MySQL 8 database so that MariaDB 10.6 can import it. Changes nothing in the database.
#   bash deploy/export-db.sh                     makes deploy/honour_crm_mariadb.sql.gz
#   bash deploy/export-db.sh /path/file.sql.gz   writes it somewhere else
# Import it into an EMPTY database: tables of the same name are dropped and replaced.
# The file holds real customer data. Delete it after the import.
set -euo pipefail

# The mysqldump on the PATH can be XAMPP's MariaDB one; the source is MySQL 8, so its own is preferred.
HOMEBREW_DUMP=/opt/homebrew/opt/mysql@8.4/bin/mysqldump
if [ -z "${MYSQLDUMP:-}" ] && [ -x "$HOMEBREW_DUMP" ]; then MYSQLDUMP="$HOMEBREW_DUMP"; fi
source "$(dirname "${BASH_SOURCE[0]}")/../scripts/common.sh"

OUT="${1:-$ROOT/deploy/honour_crm_mariadb.sql.gz}"
PARTIAL="$OUT.partial-$$"
trap 'rm -f "$PARTIAL" "${CREDENTIALS:-}"' EXIT
write_credentials

# Some client versions need the last one, others do not know it.
OPTIONS=(--single-transaction --no-tablespaces --default-character-set=utf8mb4 --quick --hex-blob)
if "$MYSQLDUMP" --help 2>/dev/null | grep -- '--set-gtid-purged' >/dev/null; then OPTIONS+=(--set-gtid-purged=OFF); fi

# These tables are created, but without their rows.
EMPTY=(jobs failed_jobs job_batches cache cache_locks sessions)
IGNORE=()
for table in "${EMPTY[@]}"; do IGNORE+=("--ignore-table=$DATABASE.$table"); done

dump() { "$MYSQLDUMP" --defaults-extra-file="$CREDENTIALS" "${OPTIONS[@]}" "$@" "$DATABASE"; }

# MariaDB 10.6 gives the first "timestamp NOT NULL" column without a default ON UPDATE CURRENT_TIMESTAMP: every later change
# of a visit or follow-up would silently move it to "now". A default written out prevents that.
# Every MySQL 8 collation has "0900" in its name (utf8mb4_0900_ai_ci, utf8mb4_0900_bin, utf8mb4_ja_0900_as_cs, ...).
for_mariadb() {
    LC_ALL=C sed -E \
        -e 's/utf8mb4_([a-z]+_)*0900_[a-z_]+/utf8mb4_unicode_ci/g' \
        -e 's/^(  `[^`]+` timestamp(\([0-9]\))? NOT NULL)(,?)$/\1 DEFAULT CURRENT_TIMESTAMP\2\3/' \
        -e 's/DEFINER *= *`[^`]*`@`[^`]*`//g'
}

# Structure and rows apart, so the replacements can never touch what a customer or colleague typed.
{
    dump --no-data --triggers | for_mariadb
    dump --no-create-info --skip-triggers "${IGNORE[@]}"
} | gzip > "$PARTIAL"

[ "$(gzip -dc "$PARTIAL" | grep -c '^-- Dump completed')" = 2 ] || fail "The export is not complete"
mv "$PARTIAL" "$OUT"
echo "Ready: $OUT ($(du -h "$OUT" | cut -f1 | tr -d ' '))"
