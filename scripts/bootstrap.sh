#!/usr/bin/env bash
# This installer only accepts a fresh demo database or an existing marked lab.
set -euo pipefail
: "${WP:?}" "${DB_HOST:?}" "${DB_USER:?}" "${DB_NAME:?}" "${DB_PASSWORD:?}" "${WCK_URL:?}" "${DEMO_PASS:?}" "${DEMO_USER:?}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
[[ "$WCK_URL" =~ ^http://127\.0\.0\.1:[0-9]+$ && "$DB_NAME" =~ ^wck_[ab]$ ]] || exit 1
cd "$WP"
if [[ ! -e wp-config.php ]]; then
  {
    cat <<'PHP'
define( 'WCK_DEMO', true );
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'DISABLE_WP_CRON', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
define( 'DISALLOW_FILE_EDIT', true );
define( 'WP_MEMORY_LIMIT', '256M' );
define( 'WP_AUTO_UPDATE_CORE', false );
define( 'WP_DEBUG_DISPLAY', false );
PHP
    php -r 'foreach (["AUTH_KEY","SECURE_AUTH_KEY","LOGGED_IN_KEY","NONCE_KEY","AUTH_SALT","SECURE_AUTH_SALT","LOGGED_IN_SALT","NONCE_SALT"] as $name) printf("define( \"%s\", \"%s\" );\n", $name, bin2hex(random_bytes(32)));'
  } | wp config create --dbname="$DB_NAME" --dbhost="$DB_HOST" --dbuser="$DB_USER" --dbpass="$DB_PASSWORD" --skip-salts --extra-php
  chmod 640 wp-config.php
fi
[[ "$(wp config get WCK_DEMO)" == true && "$(wp config get DB_NAME)" == "$DB_NAME" ]] || { echo "Refusing unmarked site"; exit 1; }
mkdir -p wp-content/mu-plugins
cp "$ROOT"/demo/{lab.php,store.css} wp-content/mu-plugins/
if ! wp core is-installed; then
  wp core install --url="$WCK_URL" --title="Бюро Север" --admin_user="$DEMO_USER" --admin_password="$DEMO_PASS" --admin_email="desk@example.test" --skip-email --locale=ru_RU
  wp option update WPLANG ru_RU
  wp theme activate storefront
  # WC CLI reads the attribute cache before its schema exists on first activation.
  wp eval 'set_transient( "wc_attribute_taxonomies", array(), 60 );'
  wp plugin activate woocommerce
  wp eval 'delete_transient( "wc_attribute_taxonomies" ); delete_transient( "_wc_activation_redirect" );'
  wp option update blog_public 0
  wp rewrite structure '/%postname%/'
fi
[[ "$(wp option get siteurl)" == "$WCK_URL" ]] || { echo "Unexpected site URL"; exit 1; }
