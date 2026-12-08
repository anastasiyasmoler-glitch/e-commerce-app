#!/usr/bin/env sh
# Release overlays: ${VAR:?…} secrets and literal APP_DEBUG=false (COMPOSE_RELEASE=1).
set -eu

ROOT="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
STACK="-f docker-compose.yml -f docker-compose.fullstack.yml -f docker-compose.release.yml"
# Ignore per-service .env on the host so ${VAR:?…} checks are not satisfied by dev placeholders.
COMPOSE_ENV_FILE="--env-file=/dev/null"
SERVICES="notification auth catalog order search analytics recommendation"

if ! command -v docker >/dev/null 2>&1; then
  echo "docker is required" >&2
  exit 1
fi

if ! docker compose version >/dev/null 2>&1; then
  echo "docker compose (v2) is required" >&2
  exit 1
fi

if ! command -v jq >/dev/null 2>&1; then
  echo "jq is required" >&2
  exit 1
fi

fail=0

for dir in $SERVICES; do
  release_yml="$ROOT/$dir/docker-compose.release.yml"
  [ -f "$release_yml" ] || continue
  if grep -qE 'APP_DEBUG:[[:space:]]*\$\{APP_DEBUG' "$release_yml"; then
    echo "FAIL: $release_yml must pin APP_DEBUG to false (not \${APP_DEBUG:-…})" >&2
    fail=1
  fi
done

export_ci_release_env() {
  export APP_URL=https://localhost
  export GATEWAY_URL=https://localhost
  export ADMIN_APP_URL=https://localhost:5174
  export GATEWAY_TRUST_SECRET=ci-gateway-trust-secret
  export JWT_SECRET=ci-jwt-secret-minimum-32-characters
  export KAFKA_SASL_PASSWORD=ci-kafka-sasl-password
  export MAIL_HOST=smtp.example.com
  export STRIPE_PUBLISHABLE=pk_test_ci
  export STRIPE_SECRET=sk_test_ci
  export STRIPE_WEBHOOK_SECRET=whsec_ci
  export AWS_ACCESS_KEY_ID=ci-minio-user
  export AWS_SECRET_ACCESS_KEY=ci-minio-secret
  export AWS_URL=http://minio:9000/catalog
  export CLICKHOUSE_PASSWORD=ci-clickhouse-pass
  export GEMINI_API_KEY=ci-gemini-key
  export OPENSEARCH_URL=http://opensearch:9200
}

export_ci_release_env
export APP_DEBUG=true

for dir in $SERVICES; do
  compose_dir="$ROOT/$dir"
  [ -f "$compose_dir/docker-compose.release.yml" ] || continue
  if ! (cd "$compose_dir" && docker compose $COMPOSE_ENV_FILE $STACK config >/dev/null 2>&1); then
    echo "FAIL: release compose config failed for $dir" >&2
    (cd "$compose_dir" && docker compose $COMPOSE_ENV_FILE $STACK config 2>&1 | head -5) >&2
    fail=1
    continue
  fi

  case "$dir" in
    auth|catalog|order|notification|analytics|recommendation)
      debug_val=$(cd "$compose_dir" && docker compose $COMPOSE_ENV_FILE $STACK config --format json \
        | jq -r '.services.back.environment.APP_DEBUG // empty' 2>/dev/null || true)
      if [ "$debug_val" != "false" ]; then
        echo "FAIL: $dir back APP_DEBUG must be false when APP_DEBUG=true on host (got: ${debug_val:-<unset>})" >&2
        fail=1
      fi
      if [ "$dir" = auth ]; then
        oidc_issuer=$(cd "$compose_dir" && docker compose $COMPOSE_ENV_FILE $STACK config --format json \
          | jq -r '.services.back.environment.OIDC_ISSUER // empty' 2>/dev/null || true)
        if [ -n "$oidc_issuer" ]; then
          echo "FAIL: auth release back OIDC_ISSUER must be empty (got: $oidc_issuer)" >&2
          fail=1
        fi
        mock_oidc=$(cd "$compose_dir" && docker compose $COMPOSE_ENV_FILE $STACK config --format json \
          | jq -r '.services.oidc // empty' 2>/dev/null || true)
        if [ -n "$mock_oidc" ]; then
          echo "FAIL: auth release compose must not include mock-oauth service (oidc)" >&2
          fail=1
        fi
      fi
      ;;
  esac
done

if (cd "$ROOT/auth" && export_ci_release_env && unset JWT_SECRET && export APP_DEBUG=true \
    && docker compose $COMPOSE_ENV_FILE $STACK config >/dev/null 2>&1); then
  echo "FAIL: auth release compose must fail when JWT_SECRET is unset" >&2
  fail=1
fi

if (cd "$ROOT/order" && export_ci_release_env && unset STRIPE_SECRET && export APP_DEBUG=true \
    && docker compose $COMPOSE_ENV_FILE $STACK config >/dev/null 2>&1); then
  echo "FAIL: order release compose must fail when STRIPE_SECRET is unset" >&2
  fail=1
fi

if (cd "$ROOT/order" && export_ci_release_env && unset STRIPE_WEBHOOK_SECRET && export APP_DEBUG=true \
    && docker compose $COMPOSE_ENV_FILE $STACK config >/dev/null 2>&1); then
  echo "FAIL: order release compose must fail when STRIPE_WEBHOOK_SECRET is unset" >&2
  fail=1
fi

if (cd "$ROOT/notification" && export_ci_release_env && unset KAFKA_SASL_PASSWORD && export APP_DEBUG=true \
    && docker compose $COMPOSE_ENV_FILE $STACK config >/dev/null 2>&1); then
  echo "FAIL: notification release compose must fail when KAFKA_SASL_PASSWORD is unset" >&2
  fail=1
fi

if [ "$fail" -ne 0 ]; then
  exit 1
fi

echo "OK: release compose is fail-closed (secrets required, APP_DEBUG pinned false)."