# Architecture

## Context

```mermaid
flowchart TB
  FE[Frontend checkout] --> GW[Auth gateway]
  GW --> ORD[Order API]
  ORD --> PG[(PostgreSQL)]
  ORD --> RD[(Redis cache)]
  ORD --> ST[Stripe]
  OUT[outbox relay] --> KF[(Kafka)]
  ORD --> OUT
  KF --> CAT[Catalog]
  KF --> NOTIF[Notification]
  KF --> AN[Analytics]
```

## Order saga

Happy path, failures, and compensations. `POST /orders` idempotency is stored in PostgreSQL (`order_idempotency_keys`), not Redis. Redis is used for Laravel cache only. Allowed status edges are defined in `App\Support\OrderTransitionPolicy` and enforced in `EloquentOrderRepository`.

Stale unpaid orders are cancelled by `saga:expire-stale-orders` (scheduler every five minutes; thresholds in `config/order.php` → `saga.stale_minutes`).

```mermaid
stateDiagram-v2
  [*] --> created: POST /orders + order.created
  created --> stock_reserved: stock.reserved
  created --> cancelled: stock.reservation_failed / saga_timeout / cancel
  stock_reserved --> payment_pending: PaymentIntent created
  stock_reserved --> cancelled: saga_timeout / cancel
  payment_pending --> paid: Stripe webhook succeeded
  payment_pending --> payment_failed: Stripe webhook failed
  payment_pending --> cancelled: saga_timeout / cancel
  paid --> confirmed: publish order.paid + order.confirmed
  paid --> cancelled: staff cancel (refund job)
  confirmed --> shipped: staff ship
  confirmed --> cancelled: staff cancel (refund job)
  payment_failed --> payment_pending: customer retries checkout
  payment_failed --> paid: late payment_intent.succeeded
  payment_failed --> cancelled: customer cancel / cleanup
  shipped --> completed: staff complete
  cancelled --> [*]
  completed --> [*]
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
    Order->>Kafka: stock.release_requested (when applicable)
  else reserved
    Order->>Stripe: PaymentIntent
    Stripe->>Order: webhook
    alt payment succeeded
      Order->>Kafka: order.paid, order.confirmed
      Order->>Kafka: stock.commit_requested
      Catalog->>Kafka: stock committed (internal)
    else payment failed
      Order->>Kafka: order.payment_failed
      Client->>Order: cancel or retry payment
      Order->>Kafka: stock.release_requested, order.cancelled
    end
  end
  Note over Order: scheduler saga:expire-stale-orders (saga_timeout cancel + release)
  Note over Order: cancel while reserved commits stock.release_requested
```

Stock **commit** (`stock.commit_requested`) runs after successful payment. **Release** (`stock.release_requested`) compensates reserved or committed stock on cancel, expiry, or failed payment cleanup.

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
  back --> redis[(Redis cache)]
  consumer[consumer] --> kafka[(Kafka)]
  outbox[outbox-relay] --> kafka
  scheduler[scheduler] --> back
```