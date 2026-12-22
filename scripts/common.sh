# Shared by backup.sh, restore.sh and release.sh. Reads .env; nothing here prints a password.

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
umask 077

fail() { echo "FAILED: $*" >&2; exit 1; }

# One value from .env, without its quotes.
env_value() {
    local line
    line="$(grep -E "^$1=" "$ROOT/.env" | tail -n 1)" || true
    line="${line#*=}"
    line="${line%$'\r'}"
    case "$line" in
        \"*\") line="${line#\"}"; line="${line%\"}" ;;
        \'*\') line="${line#\'}"; line="${line%\'}" ;;
    esac
    printf '%s' "$line"
}

[ -f "$ROOT/.env" ] || fail "There is no .env in $ROOT"

DATABASE="$(env_value DB_DATABASE)"
[ -n "$DATABASE" ] || fail "DB_DATABASE is empty in .env"
BACKUPS="$(env_value BACKUP_PATH)"
BACKUPS="${BACKUPS:-$ROOT/storage/backups}"
MYSQL="${MYSQL:-mysql}"
MYSQLDUMP="${MYSQLDUMP:-mysqldump}"
PHP="${PHP:-php}"

# The password goes into a private file, because other accounts on a shared server can read command lines.
write_credentials() {
    CREDENTIALS="$(mktemp "${TMPDIR:-/tmp}/crm-db.XXXXXX")"
    local password
    password="$(env_value DB_PASSWORD)"
    password="${password//\\/\\\\}"
    password="${password//\"/\\\"}"
    printf '[client]\nhost="%s"\nport="%s"\nuser="%s"\npassword="%s"\n' "$(env_value DB_HOST)" "$(env_value DB_PORT)" "$(env_value DB_USERNAME)" "$password" > "$CREDENTIALS"
}

checksum() { if command -v sha256sum >/dev/null; then sha256sum "$@"; else shasum -a 256 "$@"; fi; }
