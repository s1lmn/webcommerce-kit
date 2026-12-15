#!/usr/bin/env bash
set -euo pipefail
[[ "$(wp --path="$WP" config get WCK_DEMO)" == true && "$(wp --path="$WP" config get DB_NAME)" == wck_a ]] || exit 1
wp --path="$WP" eval-file "$WCK_ROOT/tests/integration/acceptance.php" --user="$DEMO_USER"
wp --path="$WP" eval-file "$WCK_ROOT/tests/integration/loopback.php" --user="$DEMO_USER"
before="$(wp --path="$WP" eval-file "$WCK_ROOT/scripts/inventory.php")"
wp --path="$WP" plugin deactivate webcommerce-kit
after="$(wp --path="$WP" eval-file "$WCK_ROOT/scripts/inventory.php")"
if [[ "${WCK_CHECK_HTTP:-0}" == 1 ]]; then
  curl -fsS "$WCK_URL/shop/" > "$WCK_ROOT/test-results/store-without-plugin.html"
  grep -q 'NORD-001' "$WCK_ROOT/test-results/store-without-plugin.html"
  echo 'PASS retail catalog served without WebCommerce Kit'
fi
wp --path="$WP" plugin activate webcommerce-kit
[[ "$before" == "$after" ]] || { echo 'Inventory changed during deactivation'; exit 1; }
echo "PASS deactivation, inventory unchanged and activation restored"
