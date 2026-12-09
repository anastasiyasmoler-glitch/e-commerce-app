#!/usr/bin/env sh
# Release/fullstack compose must not publish DB/Kafka/admin ports on the host (REVIEW §8.0.1).
# Allowed published ports: Auth gateway nginx 80 and 443 only.
set -eu

ROOT="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
STACK="-f docker-compose.yml -f docker-compose.fullstack.yml -f docker-compose.release.yml"
# Ignore per-service .env so ${VAR:?…} is satisfied by CI placeholders below, not dev files.
COMPOSE_ENV_FILE="--env-file=/dev/null"
SERVICES="notification auth catalog order search analytics recommendation observability"

if ! command -v docker >/dev/null 2>&1; then
  echo "docker is required" >&2
  exit 1
fi

if ! docker compose version >/dev/null 2>&1; then
  echo "docker compose (v2) is required" >&2
  exit 1
fi

if ! command -v jq >/dev/null 2>&1; then
  echo "jq is required to parse compose config JSON" >&2
  exit 1
fi

# Release overlays use ${VAR:?…}; CI has no per-service .env — scripts/compose-ci-release-env.sh
# shellcheck disable=SC1091
. "$(CDPATH= cd -- "$(dirname "$0")" && pwd)/compose-ci-release-env.sh"

fail=0

for dir in $SERVICES; do
  compose_dir="$ROOT/$dir"
  if [ ! -f "$compose_dir/docker-compose.yml" ]; then
    echo "SKIP: missing $dir/docker-compose.yml" >&2
    continue
  fi

  release_file=""
  if [ -f "$compose_dir/docker-compose.release.yml" ]; then
    release_file="-f docker-compose.release.yml"
  fi

  config_json=$(cd "$compose_dir" && docker compose $COMPOSE_ENV_FILE -f docker-compose.yml -f docker-compose.fullstack.yml $release_file config --format json) || {
    echo "FAIL: docker compose config failed in $dir" >&2
    fail=1
    continue
  }

  while IFS="$(printf '\t')" read -r service published; do
    [ -z "$published" ] && continue
    case "$dir:$service:$published" in
      auth:nginx:80|auth:nginx:443)
        ;;
      *)
        echo "FAIL: $dir service $service publishes host port $published (expected no published ports except auth nginx 80/443)" >&2
        fail=1
        ;;
    esac
  done <<EOF
$(printf '%s\n' "$config_json" | jq -r '
  .services // {} | to_entries[] | select(.value.ports != null) |
  .key as $svc |
  .value.ports[] |
  select(type == "object" and .published != null) |
  "\($svc)\t\(.published)"
')
EOF
done

if [ "$fail" -ne 0 ]; then
  echo "Compose published-port check failed. Run: cd <service> && docker compose $STACK config | grep published" >&2
  exit 1
fi

echo "OK: release fullstack stacks expose only auth gateway :80 and :443 on the host."