# Kafka events

Consumer group: `order-service-group`. Outbox relay publishes order facts after DB commits.

## Published topics

| Topic | Description |
| --- | --- |
| `order.created` | Order placed; triggers catalog stock reservation |
| `order.paid` | Payment succeeded |
| `order.confirmed` | Order confirmed after payment |
| `order.cancelled` | Order cancelled |
| `order.payment_failed` | Payment failed |
| `order.shipped` | Order shipped (staff) |
| `order.completed` | Order completed (staff) |
| `stock.release_requested` | Compensation — release reserved stock |

### `order.created` (publish)

```json
{
  "order_id": 1,
  "items": [
    { "product_id": 10, "store_id": 1, "quantity": 2 }
  ]
}
```

Customer-facing Kafka facts include `email` (shopper address copied from gateway identity at checkout) plus envelope fields `event_id`, `occurred_at`, and `schema_version`. Example after payment:

```json
{
  "event_id": "3f2504e0-4f89-11d3-9a0c-0305e82c3301",
  "occurred_at": "2026-10-29T12:00:00Z",
  "schema_version": 1,
  "order_id": 1,
  "email": "buyer@example.com",
  "total_cents": 1999,
  "currency": "USD"
}
```

`order.created` stays minimal (no email) for catalog reservation. Notification consumes `email` on paid, confirmed, cancelled, shipped, completed, and payment-failed topics.

## Consumed topics

| Topic | Action |
| --- | --- |
| `product.created` | Update local product snapshot |
| `product.updated` | Update snapshot when `catalog_version` is newer than stored row (stale events ignored) |
| `product.deleted` / `product.unpublished` | Remove snapshot |
| `stock.reserved` | Continue payment flow |
| `stock.reservation_failed` | Cancel order |

## Message format

UTF-8 JSON values. Checkout uses local snapshots; stock validation happens asynchronously via Catalog.
