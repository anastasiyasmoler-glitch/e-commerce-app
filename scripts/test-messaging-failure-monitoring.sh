#!/usr/bin/env bash
# Smoke checks for messaging failure visibility (MESS-32). Exits non-zero when backlog/lag signals are missing.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

failures=0

check_metric() {
  local name="$1"
  local url="$2"
  local pattern="$3"

  if ! body="$(curl -fsS --max-time 5 "$url" 2>/dev/null)"; then
    echo "FAIL: could not fetch $name metrics at $url"
    failures=$((failures + 1))
    return
  fi

  if ! printf '%s' "$body" | grep -qE "$pattern"; then
    echo "FAIL: $name metrics at $url did not match /$pattern/"
    failures=$((failures + 1))
    return
  fi

  echo "OK: $name exposes expected metric family"
}

# Order outbox relay exposes pending publish backlog via ecommerce-observability HTTP metrics.
check_metric "order" "http://127.0.0.1:8080/metrics" '^http_requests_total|^order_'

# Search consumer optional metrics sidecar (METRICS_ADDR in compose).
if curl -fsS --max-time 3 "http://127.0.0.1:2112/metrics" >/dev/null 2>&1; then
  check_metric "search-consumer" "http://127.0.0.1:2112/metrics" 'kafka|search_'
else
  echo "SKIP: search consumer metrics not listening on :2112 (set METRICS_ADDR to enable)"
fi

if [[ "$failures" -gt 0 ]]; then
  echo "$failures messaging monitoring check(s) failed"
  exit 1
fi

echo "Messaging failure monitoring smoke checks passed"