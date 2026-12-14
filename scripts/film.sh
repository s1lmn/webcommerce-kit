#!/usr/bin/env bash
# Run on the native test fixture, after WCK_CAPTURE=1 scripts/native.sh check.
set -euo pipefail
cd "$(dirname "$0")/.."
test -f .demo/upload.png
test -f test-results/benchmark.json
test -f test-results/restore.log
mkdir -p .demo/film
cp test-results/benchmark.json docs/benchmark.json
python3 - <<'PY'
import json
from pathlib import Path
raw=Path('test-results/restore.log').read_text()
record=json.loads(raw[raw.index('{\n    "before"'):])
assert record['counts_match'] and record['media_digests_match'] and not record['old_url_in_sample']
Path('docs/restore.json').write_text(json.dumps(record,indent=2)+'\n')
PY
scripts/native.sh serve > .demo/film/launch.log 2>&1 &
server=$!
trap 'kill "$server" 2>/dev/null || true; wait "$server" || true' EXIT
for i in {1..120}; do
  kill -0 "$server" || { echo "See .demo/film/launch.log"; exit 1; }
  if grep -q 'Press Ctrl+C' .demo/film/launch.log; then break; fi
  [[ "$i" != 120 ]] || exit 1
  sleep 1
done
export WCK_URL=http://127.0.0.1:8505 DEMO_USER=wck-admin
while IFS='=' read -r key val; do
  [[ "$val" =~ ^[a-f0-9]{40}$ ]] || exit 2
  case "$key" in DEMO_PASS|DEMO_CUSTOMER_PASS) export "$key=$val";; esac
done < .demo/native/secrets
node tests/record.mjs
python3 scripts/video.py
