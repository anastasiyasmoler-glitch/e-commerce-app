# Architecture

## Context

```mermaid
flowchart TB
  FE[Frontend checkout] --> GW[Auth gateway]
  GW --> ORD[Order API]
  ORD --> PG[(PostgreSQL)]
  ORD --> RD[(Redis)]
  ORD --> ST[Stripe]
  OUT[outbox relay] --> KF[(Kafka)]
  ORD --> OUT
  KF --> CAT[Catalog]
  KF --> NOTIF[Notification]
  KF --> AN[Analytics]
```

## Order saga

Happy path, failures, and compensations. `POST /orders` idempotency is stored in PostgreSQL (`order_idempotency_keys`), not Redis. Redis is used for Laravel cache only. Allowed status edges are defined in `App\Support\OrderTransitionPolicy` and enforced in `EloquentOrderRepository`.

```mermaid
stateDiagram-v2
  [*] --> pending_payment: POST /orders + order.created
  pending_payment --> awaiting_stock: stock.reserved
  pending_payment --> cancelled: stock.reservation_failed / expire / cancel
  awaiting_stock --> paid: Stripe webhook succeeded
  awaiting_stock --> payment_failed: Stripe webhook failed
  awaiting_stock --> cancelled: expire / cancel before pay
  paid --> shipped: staff ship
  paid --> cancelled: staff cancel (refund job)
  payment_failed --> cancelled: customer cancel
  shipped --> completed: staff complete
  cancelled --> [*]
```

```mermaid
sequenceDiagram
  participant Client
  participant Order
  participant Kafka
  participant Catalog
  participant Stripe

  Client->>Order: POST /orders (Idempotency-Key)
  Order->>Kafka: order.created
  Kafka->>Catalog: reserve
  Catalog->>Kafka: stock.reserved or stock.reservation_failed
  Kafka->>Order: consume
  alt reservation failed
    Order->>Kafka: order.cancelled
  else reserved
    Order->>Stripe: PaymentIntent
    Stripe->>Order: webhook
    alt payment succeeded
      Order->>Kafka: order.paid, order.confirmed
      Catalog->>Kafka: stock.commit_requested
    else payment failed
      Order->>Kafka: order.payment_failed
      Client->>Order: cancel
      Order->>Kafka: stock.release_requested, order.cancelled
    end
  end
  Note over Order: scheduler saga:expire-stale-orders (unpaid timeout)
  Note over Order: unpaid/cancel -> stock.release_requested when reserved
```

Stock **commit** (`stock.commit_requested`) runs after successful payment. **Release** (`stock.release_requested`) compensates reserved stock on cancel, expiry, or failed payment cleanup.

### Cancel / reservation race (SAGA-9)

Customer cancel while status is still `created` always publishes `stock.release_requested` (idempotent at catalog; fixes MESS-2 create+cancel DoS). If catalog reserved stock but `stock.reserved` was not applied yet, `OrderStockReservationHandler` sees `cancelled` and emits another release. Late `stock.reserved` after cancel never advances payment. Admin cancel on `paid`/`confirmed` queues a Stripe refund and sends `stock.release_requested`; catalog restocks committed lines on release.

### Known limitations

Review against production hardening: monitor expire job coverage, paid-order cancel/refund edge cases, and catalog idempotency on reservation (see service tests and `docs/events.md`).

## Outbox

```mermaid
flowchart LR
  API[HTTP handler] --> TX[Transaction]
  TX --> orders[(orders)]
  TX --> outbox[(outbox_messages)]
  relay[Outbox relay] --> outbox
  relay --> KF[(Kafka)]
```

## Runtime

```mermaid
flowchart TB
  nginx[Nginx :8445] --> back[Laravel]
  back --> sql[(PostgreSQL)]
  back --> redis[(Redis)]
  consumer[consumer] --> kafka[(Kafka)]
  outbox[outbox-relay] --> kafka
  scheduler[scheduler] --> back
```
