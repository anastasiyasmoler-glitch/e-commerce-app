#!/usr/bin/env sh
# Applies analytics ClickHouse init SQL in order (dev / CI helper — RECO-8).
set -eu

ROOT="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
INIT_DIR="${ROOT}/analytics/docker/clickhouse/init"
CLICKHOUSE_HOST="${CLICKHOUSE_HOST:-clickhouse}"
CLICKHOUSE_PORT="${CLICKHOUSE_PORT:-8123}"
CLICKHOUSE_USER="${CLICKHOUSE_USER:-default}"
CLICKHOUSE_PASSWORD="${CLICKHOUSE_PASSWORD:-}"

if [ ! -d "${INIT_DIR}" ]; then
  echo "Missing ${INIT_DIR}" >&2
  exit 1
fi

run_sql() {
  file="$1"
  echo "==> $(basename "${file}")"
  if command -v clickhouse-client >/dev/null 2>&1; then
    clickhouse-client --host "${CLICKHOUSE_HOST}" --port "${CLICKHOUSE_PORT}" \
      --user "${CLICKHOUSE_USER}" ${CLICKHOUSE_PASSWORD:+--password "${CLICKHOUSE_PASSWORD}"} \
      --multiquery < "${file}"
    return
  fi
  if command -v docker >/dev/null 2>&1; then
    docker exec -i "${CLICKHOUSE_CONTAINER:-analytics-clickhouse-1}" clickhouse-client \
      --user "${CLICKHOUSE_USER}" ${CLICKHOUSE_PASSWORD:+--password "${CLICKHOUSE_PASSWORD}"} \
      --multiquery < "${file}"
    return
  fi
  echo "Need clickhouse-client or docker (set CLICKHOUSE_CONTAINER)" >&2
  exit 1
}

for file in "${INIT_DIR}"/*.sql; do
  [ -f "${file}" ] || continue
  run_sql "${file}"
done

echo "ClickHouse migrations applied."