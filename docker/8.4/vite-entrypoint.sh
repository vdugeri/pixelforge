#!/usr/bin/env bash
set -euo pipefail

# The named node_modules volume is created root-owned. Fix ownership once,
# then run npm as the host-matching user so Linux binaries are isolated from
# the host's macOS node_modules.
: "${WWWUSER:=1000}"
: "${WWWGROUP:=1000}"

mkdir -p /var/www/html/node_modules
chown -R "${WWWUSER}:${WWWGROUP}" /var/www/html/node_modules

exec gosu "${WWWUSER}:${WWWGROUP}" bash -lc "npm install --no-audit --no-fund && npm run dev -- --host 0.0.0.0"
