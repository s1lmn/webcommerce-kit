#!/usr/bin/env bash
# No global system changes. All operations address only the explicitly named demo project.
set -euo pipefail
cd "$(dirname "$0")/.."
umask 077
mkdir -p .demo
file=.demo/local.env
if [[ ! -e "$file" ]]; then
  for key in DEMO_PASS DEMO_CUSTOMER_PASS DB_PASSWORD_A DB_PASSWORD_B DB_ROOT_A DB_ROOT_B; do
    printf '%s=%s\n' "$key" "$(openssl rand -hex 20)"
  done > "$file"
fi
unset DEMO_PASS DEMO_CUSTOMER_PASS DB_PASSWORD_A DB_PASSWORD_B DB_ROOT_A DB_ROOT_B
compose() { docker compose -p webcommerce-kit-demo -f compose.yaml --env-file "$file" "$@"; }
case "${1:-up}" in
  up)
    compose build shop
    compose up -d --no-build --wait --wait-timeout 420
    echo 'Store: http://127.0.0.1:8505/ | Back office: http://127.0.0.1:8505/wp-admin/admin.php?page=wck'
    echo 'Credentials: .demo/local.env (local only). Users: wck-admin / buyer-01 / buyer-11.'
    ;;
  backup) compose exec -T shop bash scripts/snapshot.sh ;;
  restore)
    [[ "${2:-}" == '--replace-demo-b' ]] || { echo 'Specify --replace-demo-b to replace the mirror at :8506.'; exit 2; }
    compose exec -T mirror bash scripts/restore.sh --replace-demo-b ;;
  check)
    while IFS='=' read -r key val; do
      [[ "$val" =~ ^[a-f0-9]{40}$ ]] || exit 2
      case "$key" in DEMO_PASS|DEMO_CUSTOMER_PASS) export "$key=$val";; esac
    done < "$file"
    export WCK_URL=http://127.0.0.1:8505 DEMO_USER=wck-admin
    compose exec -T shop touch /tmp/wck-pause-worker
    trap 'compose exec -T shop php -r '\''if (file_exists("/tmp/wck-pause-worker")) unlink("/tmp/wck-pause-worker");'\''' EXIT
    compose exec -T shop bash scripts/check-plugin.sh
    compose exec -T shop php -r 'unlink("/tmp/wck-pause-worker");'
    trap - EXIT
    npm test
    npm run benchmark
    ;;
  stop) compose down ;;
  logs) compose logs --tail=80 ;;
  reset)
    [[ "${2:-}" == '--delete-demo-volumes' ]] || { echo 'Specify --delete-demo-volumes. This deletes both local lab copies and snapshots.'; exit 2; }
    compose down --volumes
    ;;
  *) echo 'up | check | backup | restore --replace-demo-b | stop | logs | reset --delete-demo-volumes'; exit 2;;
esac
