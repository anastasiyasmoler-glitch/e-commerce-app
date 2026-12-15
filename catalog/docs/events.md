# Kafka events

Consumer group: `catalog-service-group`. Outbox relay: `php artisan kafka:publish-outbox` (service `outbox`).

## Published topics

Catalog and inventory facts use the shared envelope (`event_id`, `occurred_at`, `schema_version` via `ecommerce-kafka-consume`). Outbox rows are written **after commit** of the HTTP/admin transaction. Payloads include `store_id`, product/category identifiers, and `catalog_version` on product/stock events for stale-event guards downstream.

Payload shapes are built in `app/Support/*EventPayload.php` (`ProductEventPayload`, `CategoryEventPayload`, `StockEventPayload`); Eloquent observers call those builders instead of inlining arrays.

| Topic | Description |
| --- | --- |
| `product.created` | New product |
| `product.updated` | Product changed |
| `product.deleted` | Product removed |
| `product.published` | Product visible on storefront |
| `product.unpublished` | Product hidden |
| `category.created` | Category added |
| `category.updated` | Category changed |
| `category.deleted` | Category removed |
| `stock.changed` | Available quantity changed (`catalog_version` from product `updated_at`) |
| `stock.reserved` | Stock reserved for an order |
| `stock.reservation_failed` | Reservation could not be fulfilled (`reason`: `invalid_payload`, `invalid_item`, `unpublished_or_missing`, `not_enough_available`, `reservation_conflict`, `released_reservation`) |
| `stock.commit_requested` | Consumed only — finalize reserved units after payment |

Product payloads include `is_published` and `in_stock` where applicable.

## Consumed topics

| Topic | Action |
| --- | --- |
| `order.created` | Reserve stock for line items |
| `stock.release_requested` | Release active reservations or restock committed units (admin cancel after payment) |
| `stock.commit_requested` | Commit reserved stock after order payment |

### `order.created` (consume)

```json
{
  "order_id": 1,
  "items": [
    { "product_id": 10, "store_id": 1, "quantity": 2 }
  ]
}
```

## Message format

UTF-8 JSON record values. Topic name identifies the event type. Catalog publishes via the **outbox table**; rows are enqueued **after commit** of the admin/API transaction (`OutboxKafkaPublisher`). Downstream delivery is **at-least-once** (relay retries, consumers must be idempotent).
