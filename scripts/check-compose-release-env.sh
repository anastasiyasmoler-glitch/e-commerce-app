#!/usr/bin/env sh
# Release overlays use ${VAR:?…} — this fails fast in CI if release compose YAML breaks.
set -eu

ROOT="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
STACK="-f docker-compose.yml -f docker-compose.fullstack.yml -f docker-compose.release.yml"
SERVICES="notification auth catalog order search analytics recommendation"

export GATEWAY_TRUST_SECRET=ci-gateway-trust-secret
export JWT_SECRET=ci-jwt-secret-minimum-32-characters
export KAFKA_SASL_PASSWORD=ci-kafka-sasl-password
export MAIL_HOST=smtp.example.com
export STRIPE_PUBLISHABLE=pk_test_ci
export STRIPE_SECRET=sk_test_ci
export STRIPE_WEBHOOK_SECRET=whsec_ci
export AWS_ACCESS_KEY_ID=ci-minio-user
export AWS_SECRET_ACCESS_KEY=ci-minio-secret
export CLICKHOUSE_PASSWORD=ci-clickhouse-pass
export GEMINI_API_KEY=ci-gemini-key
export OPENSEARCH_URL=http://opensearch:9200

fail=0
for dir in $SERVICES; do
  compose_dir="$ROOT/$dir"
  [ -f "$compose_dir/docker-compose.release.yml" ] || continue
  if ! (cd "$compose_dir" && docker compose $STACK config >/dev/null 2>&1); then
    echo "FAIL: release compose config failed for $dir" >&2
    (cd "$compose_dir" && docker compose $STACK config 2>&1 | head -5) >&2
    fail=1
  fi
done

if [ "$fail" -ne 0 ]; then
  exit 1
fi

echo "OK: release compose files parse with required env placeholders."