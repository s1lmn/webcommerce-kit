#!/usr/bin/env bash
# Runs ONLY in the designated, disposable B site. The source database is untouched.
set -euo pipefail
: "${WP:?}" "${BACKUP:?}" "${MIRROR_URL:?}" "${SOURCE_URL:?}"
[[ "$1" == '--replace-demo-b' ]] || exit 1
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$WP"
[[ "$(wp config get WCK_DEMO)" == true && "$(wp config get DB_NAME)" == wck_b && "$(wp option get siteurl)" == "$MIRROR_URL" ]] || exit 1
[[ "$SOURCE_URL" != "$MIRROR_URL" && "$SOURCE_URL" =~ ^http://127\.0\.0\.1:[0-9]+$ && "$MIRROR_URL" =~ ^http://127\.0\.0\.1:[0-9]+$ ]] || exit 1
stage="$(realpath "$BACKUP/latest")"
[[ "$stage" == "$(realpath "$BACKUP")"/backup-???????? ]] || exit 1
(cd "$stage" && sha256sum --check SHA256SUMS)
php -r '$i=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR); if ($i["sample"]["home"]!==$argv[2] || $i["counts"]["products"]!==200) exit(1);' "$stage/before.json" "$SOURCE_URL"
# Private, trusted backup only. Reject link/device entries and path traversal.
tar -tvzf "$stage/content.tar.gz" | awk 'substr($1,1,1)!~/[-d]/{exit 1}'
tar -tzf "$stage/content.tar.gz" | awk '$0!~/^wp-content\// || $0~/(^|\/)\.\.(\/|$)/{exit 1}'
[[ ! -L wp-content ]]
umask 077
tmp="$(mktemp -d)"
tar -xzf "$stage/content.tar.gz" --no-same-owner --no-same-permissions -C "$tmp"
wp maintenance-mode activate
mv wp-content "$tmp/previous-content"
mv "$tmp/wp-content" wp-content
wp db import "$stage/db.sql"
wp search-replace "$SOURCE_URL" "$MIRROR_URL" --all-tables-with-prefix --precise --skip-columns=guid --report-changed-only --skip-plugins --skip-themes
wp cache flush
wp maintenance-mode deactivate
wp eval-file "$ROOT/scripts/inventory.php" > "$tmp/after.json"
php "$ROOT/scripts/verify-restore.php" "$stage/before.json" "$tmp/after.json" "$SOURCE_URL" "$MIRROR_URL"
