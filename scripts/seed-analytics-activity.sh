#!/usr/bin/env bash
# Drive demo traffic through the gateway so Analytics can ingest user, search, and order events.
#
# Environment:
#   SMOKE_GATEWAY_URL   Gateway base URL (default: https://192.168.56.101)
#   SMOKE_CURL          curl binary (default: curl)
#   SMOKE_MAX_TIME      Per-request timeout in seconds (default: 30)
#   SEED_EMAIL          Customer email (default: analytics-seed@example.com)
#   SEED_PASSWORD       Customer password (default: ValidP@ss1word)
#   SEED_NAME           Display name on register (default: Analytics Seed User)
#   SEED_PHONE          E.164-style phone on register (default: 375291234567)
#   SEED_STORE_ID       Catalog store id for search (default: first store from API)
#   SEED_CREATE_ORDER   When 1, create one order after login (default: 0)
#   SEED_SEARCH_QUERIES Space-separated search terms (default: sofa chair table)
set -euo pipefail

GATEWAY_URL="${SMOKE_GATEWAY_URL:-https://192.168.56.101}"
CURL="${SMOKE_CURL:-curl}"
MAX_TIME="${SMOKE_MAX_TIME:-30}"
SEED_EMAIL="${SEED_EMAIL:-analytics-seed@example.com}"
SEED_PASSWORD="${SEED_PASSWORD:-ValidP@ss1word}"
SEED_NAME="${SEED_NAME:-Analytics Seed User}"
SEED_PHONE="${SEED_PHONE:-375291234567}"
SEED_CREATE_ORDER="${SEED_CREATE_ORDER:-0}"
SEED_SEARCH_QUERIES="${SEED_SEARCH_QUERIES:-sofa chair table}"

COOKIE_JAR="$(mktemp)"
trap 'rm -f "$COOKIE_JAR"' EXIT

fail() {
  printf 'seed-analytics-activity: %s\n' "$1" >&2
  exit 1
}

command -v "$CURL" >/dev/null 2>&1 || fail "curl not found (set SMOKE_CURL)"
command -v jq >/dev/null 2>&1 || fail "jq is required to parse JSON responses"

curl_json() {
  local method="$1"
  local path="$2"
  shift 2
  "$CURL" -k -sS --max-time "$MAX_TIME" \
    -X "$method" \
    -H "Accept: application/json" \
    -H "Content-Type: application/json" \
    -b "$COOKIE_JAR" -c "$COOKIE_JAR" \
    "$@" \
    "${GATEWAY_URL}${path}"
}

extract_access_token() {
  jq -er '.access_token // empty'
}

login_user() {
  local body
  body="$(jq -nc --arg email "$SEED_EMAIL" --arg password "$SEED_PASSWORD" \
    '{email: $email, password: $password}')"
  local response
  response="$(curl_json POST /login -d "$body")"
  printf '%s' "$response" | extract_access_token
}

register_user() {
  local body
  body="$(jq -nc \
    --arg name "$SEED_NAME" \
    --arg email "$SEED_EMAIL" \
    --arg phone "$SEED_PHONE" \
    --arg password "$SEED_PASSWORD" \
    '{name: $name, email: $email, phone: $phone, password: $password, password_confirmation: $password}')"
  local response
  response="$(curl_json POST /register -d "$body")"
  printf '%s' "$response" | extract_access_token
}

ensure_access_token() {
  local token=""
  if token="$(login_user 2>/dev/null || true)" && [ -n "$token" ]; then
    printf '%s' "$token"
    return 0
  fi
  if token="$(register_user 2>/dev/null || true)" && [ -n "$token" ]; then
    printf '%s' "$token"
    return 0
  fi
  fail "could not login or register as ${SEED_EMAIL}"
}

resolve_store_id() {
  if [ -n "${SEED_STORE_ID:-}" ]; then
    printf '%s' "$SEED_STORE_ID"
    return 0
  fi
  local response
  response="$("$CURL" -k -sS --max-time "$MAX_TIME" -H "Accept: application/json" \
    "${GATEWAY_URL}/api/catalog/stores")"
  local store_id
  store_id="$(printf '%s' "$response" | jq -er '.data[0].id // empty')" \
    || fail "no stores returned from /api/catalog/stores"
  printf '%s' "$store_id"
}

run_searches() {
  local store_id="$1"
  local term
  for term in $SEED_SEARCH_QUERIES; do
    if ! "$CURL" -k -sS -o /dev/null --max-time "$MAX_TIME" \
      -H "Accept: application/json" \
      -G "${GATEWAY_URL}/api/search" \
      --data-urlencode "store_id=${store_id}" \
      --data-urlencode "q=${term}" \
      --data-urlencode "per_page=12"; then
      printf 'seed-analytics-activity: warn: search failed for term %s\n' "$term" >&2
    fi
    printf 'seed-analytics-activity: search store=%s q=%s\n' "$store_id" "$term"
  done
}

maybe_create_order() {
  local token="$1"
  local store_id="$2"
  if [ "$SEED_CREATE_ORDER" != "1" ]; then
    return 0
  fi

  local products
  products="$("$CURL" -k -sS --max-time "$MAX_TIME" -H "Accept: application/json" \
    "${GATEWAY_URL}/api/catalog/products?store_id=${store_id}&per_page=20")"
  local product_id
  product_id="$(printf '%s' "$products" | jq -er '
    [.data[] | select((.stock.available // 0) > 0)][0].id // empty
  ')" || fail "no in-stock products for store ${store_id}"

  local idem_key="seed-analytics-${SEED_EMAIL}-$(date +%s)-$$"
  local body
  body="$(jq -nc --argjson product_id "$product_id" \
    '{items: [{product_id: $product_id, quantity: 1}]}')"

  local response
  response="$(curl_json POST /api/orders -d "$body" \
    -H "Authorization: Bearer ${token}" \
    -H "Idempotency-Key: ${idem_key}")"

  local order_id
  order_id="$(printf '%s' "$response" | jq -er '.data.id // empty')" \
    || fail "order create did not return data.id"
  printf 'seed-analytics-activity: order created id=%s (status may stay payment_pending without Stripe)\n' "$order_id"
}

printf 'seed-analytics-activity: gateway=%s user=%s\n' "$GATEWAY_URL" "$SEED_EMAIL"

TOKEN="$(ensure_access_token)"
printf 'seed-analytics-activity: authenticated\n'

STORE_ID="$(resolve_store_id)"
printf 'seed-analytics-activity: store_id=%s\n' "$STORE_ID"

run_searches "$STORE_ID"
maybe_create_order "$TOKEN" "$STORE_ID"

printf 'seed-analytics-activity: done (allow Kafka consumer + ClickHouse rollups before checking admin analytics)\n'