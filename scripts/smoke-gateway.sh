#!/usr/bin/env sh
# Post-deploy smoke: gateway/nginx responds on the host (release stack publishes :443 only).
set -eu

GATEWAY_URL="${GATEWAY_URL:-https://localhost}"
CURL="${SMOKE_CURL:-curl}"
MAX_TIME="${SMOKE_MAX_TIME:-15}"

fail() {
  printf 'smoke-gateway: %s\n' "$1" >&2
  exit 1
}

command -v "$CURL" >/dev/null 2>&1 || fail "curl not found (set SMOKE_CURL)"

code=$("$CURL" -k -sS -o /dev/null -w '%{http_code}' --max-time "$MAX_TIME" "${GATEWAY_URL}/healthz" 2>/dev/null || printf '000')
if [ "$code" = "200" ]; then
  printf 'smoke-gateway: OK %s/healthz -> %s\n' "$GATEWAY_URL" "$code"
  exit 0
fi

code=$("$CURL" -k -sS -o /dev/null -w '%{http_code}' --max-time "$MAX_TIME" "${GATEWAY_URL}/up" 2>/dev/null || printf '000')
if [ "$code" = "200" ]; then
  printf 'smoke-gateway: OK %s/up -> %s\n' "$GATEWAY_URL" "$code"
  exit 0
fi

fail "gateway not healthy (last HTTP ${code}); check auth nginx and COMPOSE_RELEASE=1"