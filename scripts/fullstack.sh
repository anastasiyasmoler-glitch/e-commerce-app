#!/usr/bin/env sh
set -eu

ROOT="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

# One Compose project per service dir — avoids colliding back/sql/vendor names (ecommerce-back-1).
STACK_FILES="-f docker-compose.yml -f docker-compose.fullstack.yml"
COMPOSE_PREFIX="${COMPOSE_PROJECT_PREFIX:-ecommerce}"

cmd="${1:-up}"

ensure_network() {
  docker network inspect microservices-net >/dev/null 2>&1 \
    || docker network create microservices-net
}

compose() {
  dir=$1
  shift
  project="${COMPOSE_PREFIX}-${dir}"
  ghcr_file=""
  if [ "${COMPOSE_USE_GHCR:-0}" = "1" ] && [ -f "$ROOT/$dir/docker-compose.ghcr.yml" ]; then
    ghcr_file="-f docker-compose.ghcr.yml"
  fi
  release_file=""
  if [ "${COMPOSE_RELEASE:-0}" = "1" ] && [ -f "$ROOT/$dir/docker-compose.release.yml" ]; then
    release_file="-f docker-compose.release.yml"
  fi
  spa_file=""
  spa_profile=""
  if [ "${COMPOSE_SPA:-0}" = "1" ] && [ -f "$ROOT/$dir/docker-compose.spa.yml" ]; then
    spa_file="-f docker-compose.spa.yml"
    spa_profile="--profile spa"
  fi
  # shellcheck disable=SC2086
  (cd "$dir" && COMPOSE_PROJECT_NAME="$project" docker compose $STACK_FILES $ghcr_file $release_file $spa_file $spa_profile "$@")
}

status_stack() {
  for dir in notification auth catalog order search analytics recommendation observability; do
    printf '\n== %s ==\n' "$dir"
    compose "$dir" ps 2>/dev/null || true
  done
}

deploy_shared_root() {
  if [ -d "$ROOT/shared" ]; then
    printf '%s\n' "$ROOT"
    return 0
  fi
  if [ -d "$ROOT/../../shared" ]; then
    (CDPATH= cd -- "$ROOT/../.." && pwd)
    return 0
  fi
  return 1
}

wait_for_kafka() {
  attempts=0
  max_attempts=30
  while [ "$attempts" -lt "$max_attempts" ]; do
    if compose notification exec -T kafka /opt/kafka/bin/kafka-broker-api-versions.sh \
        --bootstrap-server localhost:9092 \
        --command-config /tmp/kafka_client.properties >/dev/null 2>&1; then
      return 0
    fi
    attempts=$((attempts + 1))
    sleep 2
  done
  echo "ERROR: Kafka did not become ready within $((max_attempts * 2)) seconds" >&2
  exit 1
}

materialize_deploy_env() {
  shared_root=$(deploy_shared_root) || return 0
  for dir in auth notification catalog order search analytics recommendation; do
    rel_env="$shared_root/shared/$dir/.env"
    cur_env="$ROOT/$dir/.env"
    if [ -f "$rel_env" ] && { [ -L "$cur_env" ] || [ ! -f "$cur_env" ]; }; then
      rm -f "$cur_env"
      cp "$rel_env" "$cur_env"
    fi
  done
}

start_service() {
  dir=$1
  required=$2
  echo "Starting $dir..."
  build_flag="--build"
  if [ "${FULLSTACK_NO_BUILD:-0}" = "1" ]; then
    build_flag=""
    compose "$dir" pull || true
  fi
  recreate_flag=""
  if [ "${COMPOSE_RELEASE:-0}" = "1" ]; then
    recreate_flag="--force-recreate"
  fi
  # shellcheck disable=SC2086
  if compose "$dir" up -d $build_flag $recreate_flag; then
    return 0
  fi
  echo "WARNING: $dir stack failed to start" >&2
  if [ "$required" = 1 ]; then
    exit 1
  fi
  return 1
}

up_stack() {
  ensure_network
  materialize_deploy_env
  echo "Starting Kafka (notification)..."
  if ! compose notification up -d kafka; then
    echo "WARNING: Kafka compose up failed (port in use?); checking existing broker..." >&2
  fi
  echo "Waiting for Kafka..."
  wait_for_kafka

  start_service auth 1
  start_service catalog 1
  start_service order 1
  start_service notification 1
  start_service search 0 || true
  start_service analytics 0 || true
  start_service recommendation 0 || true

  echo "Starting observability (Prometheus, Grafana, Jaeger)..."
  if [ "${COMPOSE_RELEASE:-0}" = "1" ]; then
    echo "Skipping host-published observability ports in release mode (use Docker network or a dev profile)."
  else
    compose observability up -d || echo "WARNING: observability failed to start" >&2
  fi

  if [ "${COMPOSE_RELEASE:-0}" = "1" ]; then
    echo "Refreshing service nginx upstreams (release recreate)..."
    for dir in auth catalog order notification search analytics recommendation; do
      compose "$dir" restart nginx 2>/dev/null || true
    done
  fi

  echo ""
  echo "Full stack is up. API: https://localhost (gateway only on host :443)."
  echo "Observability: Grafana http://localhost:3000  Prometheus http://localhost:9090  Jaeger http://localhost:16686"
  echo "Dev mail: Auth Mailhog http://localhost:8025, Notification http://localhost:8026"
  if [ "${COMPOSE_SPA:-0}" = "1" ]; then
    echo "SPAs (docker): http://127.0.0.1:5173 storefront  |  http://127.0.0.1:5174 admin"
  else
    echo "SPAs: cd frontend && npm run dev  |  cd admin && npm run dev  (or COMPOSE_SPA=1 for nginx images)"
  fi
}

down_stack() {
  echo "Stopping observability..."
  compose observability down || true

  for dir in recommendation analytics search notification order catalog auth; do
    echo "Stopping $dir..."
    compose "$dir" down || true
  done
  echo "Stacks stopped (containers removed; named volumes such as notification kafka_data are kept)."
  echo "To wipe Kafka/Mongo/SQL data:  docker volume rm <project>_kafka_data  (see: docker volume ls)"
  echo "Network microservices-net is left in place (shared with partial runs)."
}

case "$cmd" in
  up) up_stack ;;
  down) down_stack ;;
  status) status_stack ;;
  *)
    echo "Usage: $0 {up|down|status}" >&2
    echo "  down stops containers but keeps named volumes (Kafka, DB). Use COMPOSE_RELEASE=1 for prod overlays." >&2
    exit 1
    ;;
esac
