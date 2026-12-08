# Kafka events (monorepo index)

Facts flow through the shared broker in Notification compose (`kafka:9092` on `microservices-net`). HTTP request/response between services is not used for business choreography.

## Cross-service map

Topic-level producers, consumers, and consumer groups: **[kafka-event-matrix.md](kafka-event-matrix.md)**.

## Per-service payload docs

| Service | Detail |
| --- | --- |
| [auth/docs/events.md](../auth/docs/events.md) | `user.registered` |
| [catalog/docs/events.md](../catalog/docs/events.md) | Catalog facts and inventory |
| [order/docs/events.md](../order/docs/events.md) | Order saga publish/consume |
| [notification/docs/events.md](../notification/docs/events.md) | Email triggers |
| [search/docs/events.md](../search/docs/events.md) | Indexing + `search.performed` offsets |
| [analytics/docs/events.md](../analytics/docs/events.md) | Ingest topics |
| [recommendation/docs/events.md](../recommendation/docs/events.md) | Catalog projection ingest |

Broker operations (volumes, SASL, wipe): [notification/docs/kafka-broker.md](../notification/docs/kafka-broker.md).