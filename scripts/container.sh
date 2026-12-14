#!/usr/bin/env bash
set -euo pipefail
cd "$WCK_ROOT"
if [[ ! -e "$WP/wp-config.php" ]]; then
  cp -R "$TEMPLATE/." "$WP/"
fi
bash scripts/bootstrap.sh
if [[ "$DB_NAME" == wck_a ]]; then
  (cd "$WP"; wp plugin install "$WCK_ROOT/dist/webcommerce-kit.zip" --activate --force; wp plugin is-active webcommerce-kit)
  wp --path="$WP" eval-file "$WCK_ROOT/demo/catalog.php" --user="$DEMO_USER"
  wp --path="$WP" eval-file "$WCK_ROOT/demo/seed.php" --user="$DEMO_USER"
  bash scripts/worker.sh &
fi
exec php -S 0.0.0.0:8080 -t "$WP" "$WCK_ROOT/demo/router.php"
