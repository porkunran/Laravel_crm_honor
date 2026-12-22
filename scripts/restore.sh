#!/bin/bash
# Puts a backup back: the database and the uploaded files. Everything since that backup is replaced.
#   bash scripts/restore.sh 2027-03-20_023000          asks before it starts
#   bash scripts/restore.sh 2027-03-20_023000 --yes    for a one-time cron job, where nobody can answer
# What is there now is backed up first, and the replaced files stay in storage/app-before-<time>.
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/common.sh"

NAME="${1:-}"
[ -n "$NAME" ] || { echo "Which backup? Newest last:"; ls "$BACKUPS" 2>/dev/null; exit 1; }
FROM="$BACKUPS/$NAME"
[ -d "$FROM" ] || fail "There is no backup $FROM"

(cd "$FROM" && checksum -c checksums.txt >/dev/null) || fail "The backup is damaged: its checksums do not match. Nothing was changed."

if [ "${2:-}" != "--yes" ]; then
    read -r -p "This replaces everything in the database $DATABASE and all uploaded files with $NAME. Type the database name to go on: " answer
    [ "$answer" = "$DATABASE" ] || fail "Nothing was changed"
fi

cd "$ROOT"
NOW="$(date +%Y-%m-%d_%H%M%S)"
CHANGED=no
finish() {
    local status=$?
    rm -rf "${CREDENTIALS:-}" "$ROOT/storage/.restore-$NOW"
    if [ $status -ne 0 ]; then
        if [ $CHANGED = yes ]; then
            echo "The restore stopped halfway. The CRM stays closed. Fix the cause and run it again, or restore the backup made just before: ${SAFETY:-none}" >&2
        else
            "$PHP" artisan up >/dev/null 2>&1 || true
            echo "Nothing was changed" >&2
        fi
    fi
}
trap finish EXIT

"$PHP" artisan down --retry=60 >/dev/null
# Background work that is running now may still write for a moment.
"$PHP" artisan queue:restart >/dev/null 2>&1 || true
sleep "${RESTORE_WAIT:-10}"

bash "$ROOT/scripts/backup.sh"
SAFETY="$(cd "$BACKUPS" && ls -d 20* | tail -n 1)"
echo "Backed up what is there now: $SAFETY"

# Unpacked before anything is replaced, so a full disk is noticed in time.
mkdir "$ROOT/storage/.restore-$NOW"
tar -xzf "$FROM/files.tar.gz" -C "$ROOT/storage/.restore-$NOW"

write_credentials
CHANGED=yes
"$PHP" artisan db:wipe --force >/dev/null
gzip -dc "$FROM/database.sql.gz" | "$MYSQL" --defaults-extra-file="$CREDENTIALS" --default-character-set=utf8mb4 "$DATABASE"

mv "$ROOT/storage/app" "$ROOT/storage/app-before-$NOW"
mv "$ROOT/storage/.restore-$NOW/app" "$ROOT/storage/app"

# A backup from before an update lacks its newest tables.
"$PHP" artisan migrate --force
"$PHP" artisan up >/dev/null
echo "Restored $NAME. The files that were replaced are in storage/app-before-$NOW; delete them once all is well."
