#!/bin/sh
# Builds dist/iptv-site.zip (one top-level iptv-site/ folder) without tests, local config or logs.
set -e
cd "$(dirname "$0")/.."
OUT="$(pwd)/../dist/iptv-site.zip"
TMP="$(mktemp -d)"
mkdir -p "$TMP/iptv-site" "$(dirname "$OUT")"
tar --exclude=./tests --exclude=./bin --exclude=./app/config.php --exclude='./storage/logs/*.log' --exclude=./storage/cron.lock --exclude=./storage/cache --exclude=./storage/originals --exclude=./.gitignore --exclude='./uploads/20*' -cf - . | tar -xf - -C "$TMP/iptv-site"
rm -f "$OUT"
(cd "$TMP" && zip -qr -X "$OUT" iptv-site)
rm -rf "$TMP"
echo "Built $OUT"
