#!/usr/bin/env bash
# Builds the documentation site into _site/ (or the folder given as $1).
# Needs PHP 8 and `composer install` to have been run.
#
#   bash docs/build.sh            # build into _site/
#   php -S 127.0.0.1:8000 -t _site  # preview at http://127.0.0.1:8000
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
out="${1:-$root/_site}"
port="${DEMO_PORT:-8137}"

rm -rf "$out"
mkdir -p "$out"
cp "$root"/docs/*.html "$root"/docs/*.css "$root"/docs/*.js "$root/docs/favicon.svg" "$out"/
touch "$out/.nojekyll"

# Render the live demo with the real library.
php -S "127.0.0.1:$port" -t "$root/docs/demo" >/dev/null 2>&1 &
server=$!
trap 'kill "$server" 2>/dev/null || true' EXIT

for _ in $(seq 1 50); do
  curl -s -o /dev/null "http://127.0.0.1:$port/" && break
  sleep 0.1
done

curl -s "http://127.0.0.1:$port/index.php" -o "$out/demo.html"
curl -s -H 'Accept: application/json' "http://127.0.0.1:$port/index.php" -o "$out/demo.json"

grep -q 'Payment gateway timeout' "$out/demo.html" || { echo "demo.html was not rendered" >&2; exit 1; }
grep -q '"type": "RuntimeException"' "$out/demo.json" || { echo "demo.json was not rendered" >&2; exit 1; }

echo "Site built in $out"
