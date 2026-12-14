#!/usr/bin/env bash
# Immutable WP/WC/Storefront/CLI archives. Translation packs can be refreshed upstream:
# skip changed language files (keep WordPress English) instead of trusting new bytes.
set -euo pipefail
: "${ARTIFACTS:?}" "${TEMPLATE:?}"
mkdir -p "$ARTIFACTS" "$TEMPLATE"
cd "$ARTIFACTS"
get() {
  local name=$1 sha=$2 url=$3
  if [[ ! -f "$name" ]] || ! echo "$sha  $name" | sha256sum --check --status; then
    curl --connect-timeout 12 --max-time 200 --retry 3 --fail --location --silent --show-error "$url" -o "$name.part" || return 1
    echo "$sha  $name.part" | sha256sum --check --status || return 1
    mv "$name.part" "$name"
  fi
}
get wp.tgz acacf7a3a824549863e0815ad0f6b2733af8e57483957d44144bf1ba0fa8fc40 https://wordpress.org/wordpress-7.2.tar.gz
get wc.zip fc14c4f29b37ce23074bddd243784dcffdd4f991cfe87c24c2a5ff3278881455 https://downloads.wordpress.org/plugin/woocommerce.11.3.2.zip
get storefront.zip 163b5bf217dad76a823432d8c01598ab3dc3f15cbdd69067b98f5a6ddf05c1c4 https://downloads.wordpress.org/theme/storefront.4.6.2.zip
get wp-cli.phar 9fa301a5a49818abc77f5a0c70656978487cefc53150c1abc3ac2562d733a161 https://github.com/wp-cli/wp-cli/releases/download/v3.0.1/wp-cli-3.0.1.phar
chmod 755 wp-cli.phar
tar -xzf wp.tgz --strip-components=1 -C "$TEMPLATE"
unzip -qo wc.zip -d "$TEMPLATE/wp-content/plugins"
unzip -qo storefront.zip -d "$TEMPLATE/wp-content/themes"
if get wp-ru.zip 8b25b5642c47f279b25270a2f6e8e2b6883a6694eec9aa51f212634d633c3ec7 https://downloads.wordpress.org/translation/core/7.2/ru_RU.zip; then
  unzip -qo wp-ru.zip -d "$TEMPLATE/wp-content/languages"
else
  echo "WordPress RU language pack changed; skipping optional files."
fi
if get wc-ru.zip 3e6bc8365c6f7509e558fcc0a4a28d4fb395e4b5bda397a877ed69077006cae1 https://downloads.wordpress.org/translation/plugin/woocommerce/11.3.2/ru_RU.zip; then
  unzip -qo wc-ru.zip -d "$TEMPLATE/wp-content/languages/plugins"
else
  echo "WooCommerce RU language pack changed; skipping optional files."
fi
