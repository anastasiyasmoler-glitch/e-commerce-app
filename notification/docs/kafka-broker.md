# Kafka broker (Notification compose)

The monorepo runs one Apache Kafka broker in `notification/docker-compose.yml`. Other Laravel services connect as clients on the external Docker network `microservices-net` (`KAFKA_BROKERS=kafka:9092`).

## Data persistence

| Storage | Compose key | Container path | Contents |
| --- | --- | --- | --- |
| Broker log segments | `kafka_data` (named volume) | `/var/lib/kafka/data` (`KAFKA_LOG_DIRS`) | Topic partitions, consumer group offsets, transaction metadata |

- `docker compose down` stops containers but **keeps** named volumes, including `kafka_data`. Topics and offsets survive a normal restart.
- `docker compose down -v`, or `docker volume rm <compose_project>_kafka_data`, **deletes** broker data. Unconsumed messages and committed offsets are lost. Services that keep facts in PostgreSQL/Mongo outbox tables can republish; ephemeral in-flight Kafka records cannot be recovered.
- `scripts/fullstack.sh stop` removes containers only and leaves named volumes intact (see script output for volume names).

To list volumes: `docker volume ls | grep kafka_data`. The prefix depends on the compose project name (often `notification_kafka_data` when started from `notification/`).

## Dev vs release overlays

| Compose file | Host publish of 9092 | Application bind mounts |
| --- | --- | --- |
| `docker-compose.yml` | No (internal `kafka:9092` only) | Dev mounts for PHP sources |
| `docker-compose.fullstack.yml` | No | Used by `fullstack.sh` |
| `docker-compose.release.yml` | No | Vendor bind mount removed; rebuild image after dependency changes |

SASL PLAIN is enabled in all profiles. Set `KAFKA_SASL_PASSWORD` in `notification/.env` and matching client env in Auth, Catalog, Order, and other producers/consumers.

## Consumer groups (reference)

Operational groups are configured per service (`config/kafka.php` / Search env). Full topic map: [docs/kafka-event-matrix.md](../../docs/kafka-event-matrix.md).

| Group id | Service | Role |
| --- | --- | --- |
| `notification-service-group` | Notification | Customer email facts |
| `catalog-service-group` | Catalog | Order saga + outbox relay |
| `order-service-group` | Order | Product snapshot + stock results |
| `search-service-group` | Search | OpenSearch indexing |
| `analytics-service-group` | Analytics | ClickHouse ingest |
| `recommendation-service-group` | Recommendation | Catalog projection + vectors |

Resetting `kafka_data` clears committed offsets for all groups. After a wipe, consumers recreate groups using each service’s offset policy (Search defaults to `first` — see `search/docs/events.md`).

## After wiping broker data

1. Restart `kafka` and consumer/outbox workers for every service that uses the broker.
2. Consumer groups are recreated from configured `group.id` values; offsets start at policy defaults (typically latest or earliest per client config).
3. Do not assume historical topics still exist — producers must emit new facts from durable stores (Order/Catalog outbox, Auth publishers) where the platform supports replay.