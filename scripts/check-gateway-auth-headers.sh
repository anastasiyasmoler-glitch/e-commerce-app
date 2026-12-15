#!/usr/bin/env sh
# Static guard: staff/customer auth_request blocks must set X-Auth-* proxy headers.
set -eu

ROOT="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
CONF="$ROOT/auth/docker/nginx/nginx.conf"

if [ ! -f "$CONF" ]; then
  echo "Missing $CONF" >&2
  exit 1
fi

fail=0
check_block() {
  needle=$1
  line=$(grep -n "$needle" "$CONF" | head -1 | cut -d: -f1) || line=""
  if [ -z "$line" ]; then
    echo "WARN: $needle not found in nginx.conf" >&2
    return
  fi
  block=$(sed -n "${line},$((line + 40))p" "$CONF")
  if ! printf '%s\n' "$block" | grep -q 'auth_request_set.*auth_user_id'; then
    echo "FAIL: $needle missing auth_request_set for user id" >&2
    fail=1
  fi
  if ! printf '%s\n' "$block" | grep -q 'proxy_set_header X-Auth-User-Id'; then
    echo "FAIL: $needle missing proxy_set_header X-Auth-User-Id" >&2
    fail=1
  fi
  if ! printf '%s\n' "$block" | grep -q 'proxy_set_header X-Gateway-Trust'; then
    echo "FAIL: $needle missing proxy_set_header X-Gateway-Trust" >&2
    fail=1
  fi
}

check_block 'location /api/notifications'
check_block 'location /api/orders'
check_block 'location /api/analytics'
check_block 'location /api/recommendations'

# Staff-only reindex (uses _auth_check like analytics).
reindex_line=$(grep -n 'location = /api/recommendations/reindex' "$CONF" | head -1 | cut -d: -f1) || reindex_line=""
if [ -n "$reindex_line" ]; then
  block=$(sed -n "${reindex_line},$((reindex_line + 35))p" "$CONF")
  if ! printf '%s\n' "$block" | grep -q 'auth_request_set.*auth_user_id'; then
    echo "FAIL: reindex missing auth_request_set for user id" >&2
    fail=1
  fi
  if ! printf '%s\n' "$block" | grep -q 'proxy_set_header X-Auth-User-Id'; then
    echo "FAIL: reindex missing proxy_set_header X-Auth-User-Id" >&2
    fail=1
  fi
fi

if [ "$fail" -ne 0 ]; then
  exit 1
fi

echo "OK: gateway auth header propagation checks passed."