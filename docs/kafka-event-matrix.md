# Kafka topic ↔ service matrix

Single broker: `notification/docker-compose.yml` (`hostname: kafka`). Clients set `KAFKA_BROKERS=kafka:9092` and SASL credentials from each service `.env`.

| Topic | Publisher | Consumers (group) |
| --- | --- | --- |
| `user.registered` | Auth | Notification (`notification-service-group`), Analytics (`analytics-service-group`) |
| `product.created` | Catalog (outbox) | Order (`order-service-group`), Search (`search-service-group`), Recommendation (`recommendation-service-group`) |
| `product.updated` | Catalog | Order, Search, Recommendation |
| `product.deleted` | Catalog | Order, Search, Recommendation |
| `product.published` | Catalog | Order, Search, Recommendation |
| `product.unpublished` | Catalog | Order, Search, Recommendation |
| `category.created` | Catalog | Search |
| `category.updated` | Catalog | Search |
| `category.deleted` | Catalog | Search |
| `stock.changed` | Catalog | Search, Recommendation |
| `stock.reserved` | Catalog | Order |
| `stock.reservation_failed` | Catalog | Order |
| `order.created` | Order (outbox) | Catalog (`catalog-service-group`) |
| `stock.release_requested` | Order | Catalog |
| `order.paid` | Order | Notification, Analytics |
| `order.confirmed` | Order | Notification |
| `order.cancelled` | Order | Notification, Analytics |
| `order.payment_failed` | Order | Notification, Analytics |
| `order.shipped` | Order | Notification, Analytics |
| `order.completed` | Order | Notification, Analytics |
| `search.performed` | Search | Analytics |
| `notifications.dlq` | Notification (DLQ relay) | Notification DLQ worker |
| `notifications.consumer.dlq` | Notification | Notification DLQ worker |
| `catalog.consumer.dlq` | Catalog | Catalog (manual replay) |
| `order.consumer.dlq` | Order | Order (manual replay) |
| `analytics.consumer.dlq` | Analytics | Analytics (manual replay) |
| `recommendation.consumer.dlq` | Recommendation | Recommendation (manual replay) |
| `search.consumer.dlq` | Search | Search (manual replay) |

Payload shapes and versioning live in each service `docs/events.md`. Search documents **consumer offset policy** (`KAFKA_START_OFFSET`) in [search/docs/events.md](../search/docs/events.md).