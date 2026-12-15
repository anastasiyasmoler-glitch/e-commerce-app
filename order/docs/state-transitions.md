# Order status transitions

Source of truth: `App\Support\OrderTransitionPolicy`. `EloquentOrderRepository` rejects any edge not listed here.

## Transition table

| From | To | Typical trigger |
| --- | --- | --- |
| `created` | `stock_reserved` | Kafka `stock.reserved` |
| `created` | `cancelled` | Kafka `stock.reservation_failed` (business), customer cancel, `saga:expire-stale-orders` |
| `stock_reserved` | `payment_pending` | `OrderStockReservationHandler` after reserve (PaymentIntent created) |
| `stock_reserved` | `cancelled` | Customer cancel, saga timeout |
| `payment_pending` | `paid` | Stripe webhook `payment_intent.succeeded` |
| `payment_pending` | `cancelled` | Customer cancel, saga timeout |
| `paid` | `confirmed` | `OrderPaymentService` after webhook (outbox `order.paid` + `order.confirmed`) |
| `paid` | `cancelled` | Staff cancel (`CancelOrderService`, refund job) |
| `confirmed` | `shipped` | Staff fulfillment API |
| `confirmed` | `cancelled` | Staff cancel (refund + stock release) |
| `shipped` | `completed` | Staff complete API |
| `payment_failed` | `payment_pending` | Customer retries checkout (new PaymentIntent path) |
| `payment_failed` | `paid` | Late `payment_intent.succeeded` webhook |
| `payment_failed` | `cancelled` | Customer cancel / cleanup |
| `cancelled` | _(terminal)_ | — |
| `completed` | _(terminal)_ | — |

## Payment webhook nuance

A failed Stripe attempt may publish `order.payment_failed` while the order **remains** `payment_pending` so the customer can retry without an illegal status hop. The `payment_failed` status is used when the saga moves the order into an explicit recovery/cleanup path (`OrderTransitionPolicy` docblock).

## Kafka side effects (not always a status change)

| Situation | Outbox / Kafka |
| --- | --- |
| Order placed | `order.created` (same DB transaction as insert) |
| Cancel or expiry before payment | `stock.release_requested`, often `order.cancelled` |
| Payment confirmed | `stock.commit_requested`, `order.paid`, `order.confirmed` |
| Payment failed (customer-visible) | `order.payment_failed` |
| Admin cancel after payment | Refund job + `stock.release_requested` + `order.cancelled` |

## Staff vs customer

- Customer `POST /orders/{id}/cancel` — allowed only before fulfillment rules in `OrderPolicy` (not from arbitrary staff-only states).
- `confirmed` → `shipped` → `completed` and staff cancel from `paid`/`confirmed` go through fulfillment/admin handlers, not the customer cancel route.

## Related docs

- [architecture.md](architecture.md) — saga sequence diagrams
- [saga-resumability.md](saga-resumability.md) — idempotent redelivery and outbox replay (MESS-12)