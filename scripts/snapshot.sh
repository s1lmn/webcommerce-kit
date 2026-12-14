#!/usr/bin/env bash
# Local-only backup of the marked source. Never include DB credentials or wp-config.php.
set -euo pipefail
: "${WP:?}" "${BACKUP:?}" "${WCK_URL:?}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$WP"
[[ "$(wp config get WCK_DEMO)" == true && "$(wp config get DB_NAME)" == wck_a && "$(wp option get siteurl)" == "$WCK_URL" && "$WCK_URL" =~ ^http://127\.0\.0\.1:[0-9]+$ ]] || exit 1
umask 077
mkdir -p "$BACKUP"
[[ ! -e "$BACKUP/latest" || -d "$BACKUP/latest" ]] || exit 1
stage="$(mktemp -d "$BACKUP/backup-XXXXXXXX")"
wp eval-file "$ROOT/scripts/inventory.php" > "$stage/before.json"
wp db export "$stage/db.sql" --single-transaction --skip-lock-tables --add-drop-table
tar -czf "$stage/content.tar.gz" --exclude=wp-content/cache --exclude=wp-content/upgrade --exclude=wp-content/uploads/wc-logs -C "$WP" wp-content
(
  cd "$stage"
  sha256sum content.tar.gz db.sql before.json > SHA256SUMS
  sha256sum --check SHA256SUMS
)
ln -sfn "$(basename "$stage")" "$BACKUP/latest"
printf 'Snapshot %s, integrity checked.\n' "$(basename "$stage")"
