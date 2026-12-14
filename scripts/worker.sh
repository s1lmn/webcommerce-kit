#!/usr/bin/env bash
set -eu
while :; do
  if [[ ! -f /tmp/wck-pause-worker ]]; then
    wp --path="$WP" eval 'ActionScheduler::runner()->run();' || echo "Queue runner failed; inspect WooCommerce logs."
  fi
  sleep 4
done
