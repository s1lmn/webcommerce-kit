#!/usr/bin/env bash
# Alternative to Compose for a local, unprivileged Linux development machine.
set -Eeuo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
[[ "$(id -u)" != 0 ]] || { echo 'Run as an unprivileged user only.'; exit 2; }
mode=${1:-serve}
[[ "$mode" == serve || "$mode" == check ]] || { echo 'Use serve | check'; exit 2; }
for tool in php mariadb mariadbd mariadb-install-db curl sha256sum openssl tar unzip; do
  command -v "$tool" >/dev/null || { echo "Missing $tool"; exit 1; }
done
php -r 'foreach (["gd","mbstring","mysqli","simplexml","xmlwriter","zip","curl"] as $ext) if (!extension_loaded($ext)) {echo "Missing PHP extension $ext\n"; exit(1);}'
sha256sum -c dist/webcommerce-kit.zip.sha256
umask 077
STATE="$ROOT/.demo/native"
export WCK_ROOT="$ROOT" ARTIFACTS="$ROOT/.demo/downloads" TEMPLATE="$STATE/template" BACKUP="$STATE/backups"
mkdir -p "$STATE/bin" "$ARTIFACTS" "$ROOT/test-results"
exec 9>"$STATE/running.lock"
flock -n 9 || { echo "Local demo already running"; exit 2; }
export WP="$STATE/a" MIRROR="$STATE/b" WP_CLI_CACHE_DIR="$STATE/wp-cache"
export WCK_URL=http://127.0.0.1:8505 MIRROR_URL=http://127.0.0.1:8506 DEMO_USER=wck-admin
mkdir -p "$WP" "$MIRROR"
if [[ ! -e "$STATE/secrets" ]]; then
  for key in DEMO_PASS DEMO_CUSTOMER_PASS DB_PASSWORD_A DB_PASSWORD_B; do
    printf '%s=%s\n' "$key" "$(openssl rand -hex 20)"
  done > "$STATE/secrets"
fi
while IFS='=' read -r key val; do
  [[ "$val" =~ ^[a-f0-9]{40}$ ]] || exit 2
  case "$key" in DEMO_PASS|DEMO_CUSTOMER_PASS|DB_PASSWORD_A|DB_PASSWORD_B) export "$key=$val";; esac
done < "$STATE/secrets"
scripts/fetch.sh
ln -sfn "$ARTIFACTS/wp-cli.phar" "$STATE/bin/wp"
export PATH="$STATE/bin:$PATH"
for site in "$WP" "$MIRROR"; do
  if [[ ! -e "$site/wp-config.php" ]]; then cp -R "$TEMPLATE/." "$site/"; fi
done
pids=()
cleanup() {
  for pid in "${pids[@]}"; do kill "$pid" 2>/dev/null || true; done
  wait || true
}
trap cleanup EXIT
trap 'exit 130' INT TERM
for site in a b; do
  db=wck_$site
  data="$STATE/db-$site"
  if [[ "$site" == "a" ]]; then port=38505; pass="$DB_PASSWORD_A"; else port=38506; pass="$DB_PASSWORD_B"; fi
  base="${MARIADB_BASEDIR:-/usr}"
  if [[ ! -d "$data/mysql" ]]; then
    mariadb-install-db --no-defaults --basedir="$base" --datadir="$data" --auth-root-authentication-method=socket --skip-test-db > "$STATE/init-$site.log" 2>&1
  fi
  cat > "$STATE/init-$site.sql" <<SQL
CREATE DATABASE IF NOT EXISTS $db;
CREATE USER IF NOT EXISTS '$db'@'127.0.0.1' IDENTIFIED BY '$pass';
GRANT ALL ON $db.* TO '$db'@'127.0.0.1';
SQL
  mariadbd --no-defaults --basedir="$base" --datadir="$data" --bind-address=127.0.0.1 --port="$port" --socket='' --init-file="$STATE/init-$site.sql" --pid-file="$STATE/db-$site.pid" --innodb-buffer-pool-size=64M > "$STATE/db-$site.log" 2>&1 &
  pids+=("$!")
  for i in {1..60}; do
    kill -0 "${pids[-1]}" || { echo "See db-$site.log"; exit 1; }
    if MYSQL_PWD="$pass" mariadb --no-defaults -h127.0.0.1 "-u$db" "-P$port" -e "SELECT 1" >/dev/null 2>&1; then break; fi
    [[ $i != 60 ]] || exit 1
    sleep .25
  done
done
DB_HOST=127.0.0.1:38505 DB_NAME=wck_a DB_USER=wck_a DB_PASSWORD="$DB_PASSWORD_A" scripts/bootstrap.sh
WP="$MIRROR" DB_HOST=127.0.0.1:38506 DB_NAME=wck_b DB_USER=wck_b DB_PASSWORD="$DB_PASSWORD_B" WCK_URL="$MIRROR_URL" scripts/bootstrap.sh
(cd "$WP"; wp plugin install "$WCK_ROOT/dist/webcommerce-kit.zip" --activate --force; wp plugin is-active webcommerce-kit)
wp --path="$WP" eval-file "$ROOT/demo/catalog.php" --user="$DEMO_USER"
wp --path="$WP" eval-file "$ROOT/demo/seed.php" --user="$DEMO_USER"
for site in a b; do
  if [[ "$site" == a ]]; then port=8505; else port=8506; fi
  php -d upload_max_filesize=10M -d post_max_size=12M -d memory_limit=512M -S "127.0.0.1:$port" -t "$STATE/$site" "$ROOT/demo/router.php" > "$STATE/web-$site.log" 2>&1 &
  pids+=("$!")
  for i in {1..60}; do
    kill -0 "${pids[-1]}" || { echo "See web-$site.log"; exit 1; }
    if curl -sf -o /dev/null "http://127.0.0.1:$port/wp-includes/css/dashicons.min.css"; then break; fi
    [[ "$i" != 60 ]] || exit 1
    sleep .2
  done
done
echo "Shop: $WCK_URL/ | Admin: $WCK_URL/wp-admin/admin.php?page=wck | credentials: .demo/native/secrets"
if [[ "$mode" == check ]]; then
  [[ -x node_modules/.bin/playwright && -x vendor/bin/phpcs ]] || { echo 'Install Composer and Playwright test dependencies first.'; exit 1; }
  vendor/bin/phpcs
  vendor/bin/phpunit tests/unit
  if ! wp --path="$MIRROR" plugin is-installed webcommerce-kit; then
    WCK_URL="$MIRROR_URL" node tests/upload.mjs
  fi
  WCK_CHECK_HTTP=1 scripts/check-plugin.sh
fi
scripts/worker.sh > "$STATE/worker.log" 2>&1 &
worker=$!
pids+=("$worker")
if [[ "$mode" == check ]]; then
  npm test
  npm run benchmark
  kill "$worker"
  wait "$worker" || true
  scripts/snapshot.sh
  WP="$MIRROR" SOURCE_URL="$WCK_URL" scripts/restore.sh --replace-demo-b | tee test-results/restore.log
  curl -fsS "$MIRROR_URL/" > "$STATE/probe.html"
  grep -q 'nord-hero' "$STATE/probe.html"
  echo 'PASS restored shop serves the native WooCommerce homepage'
else
  echo 'Press Ctrl+C to stop. Files stay under .demo/native.'
  wait -n
fi
