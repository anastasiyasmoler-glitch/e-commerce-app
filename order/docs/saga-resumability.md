# Saga resumability (partial)

Order choreography is **not** a centralized state machine. Resumability means Kafka redelivery and outbox replay do not corrupt order state when a step already succeeded.

## What is resumable today

| Step | Trigger | Resume behavior |
| --- | --- | --- |
| Stock reserved → payment | `stock.reserved` consumer (`OrderStockReservationHandler`) | If the order is already `stock_reserved`, payment setup runs again without changing the status edge illegally. Covered by `OrderStockReservationHandlerTest::test_stock_reserved_redelivery_resumes_payment_setup`. |
| Outbox publish | `outbox:publish` worker | Rows stay `pending` until Kafka ack; failed publishes increment attempts with backoff (`OutboxPublisherService`). Same payload is retried; consumers must stay idempotent. |
| Create order | `POST /orders` + `Idempotency-Key` | PostgreSQL `order_idempotency_keys` returns the existing order id for the same key and body fingerprint (`CreateOrderService`). |

## What is not resumable yet

- No persisted “saga step cursor” in Redis or PostgreSQL beyond order status and outbox rows.
- Retrying from arbitrary failure points (for example replay `order.created` after partial handler work) is not modeled as a dedicated saga engine.
- Infrastructure `stock.reservation_failed` with `failure_kind: infrastructure` leaves the order in `created` for a later catalog retry (MESS-11); Order does not auto-cancel.

See [architecture.md](architecture.md) for the full flow and [state-transitions.md](state-transitions.md) for allowed status edges.