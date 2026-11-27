# Kafka event matrix (code snapshot)

Facts only over Kafka (no request/response). Topic name = event type. Most PHP producers use transactional **outbox** + relay; Auth `user.registered` uses direct publish; Search `search.performed` publishes from the Go API handler.

## Legend

| Consumer | Meaning |
| --- | --- |
| ✓ | Subscribed in `config/kafka.php` / Go consumer config |
| — | Not subscribed (may still be forwarded by analytics if listed) |

## Order lifecycle

| Topic | Producers | Notification | Order | Catalog | Search | Analytics | Recommendation |
| --- | --- | --- | --- | --- | --- | --- | --- |
| `order.created` | Order | — | — | ✓ reserve | — | ✓ | — |
| `stock.reserved` | Catalog | — | ✓ | — | — | — | — |
| `stock.reservation_failed` | Catalog | — | ✓ | — | — | — | — |
| `stock.release_requested` | Order | — | ✓ | ✓ release | — | — | — |
| `stock.commit_requested` | Order | — | ✓ | ✓ commit | — | — | — |
| `order.paid` | Order | ✓ | — | — | — | ✓ | — |
| `order.confirmed` | Order | ✓ | — | — | — | ✓ | — |
| `order.payment_failed` | Order | ✓ | — | — | — | ✓ | — |
| `order.cancelled` | Order | ✓ | — | — | — | ✓ | — |
| `order.shipped` | Order | ✓ | — | — | — | ✓ | — |
| `order.completed` | Order | ✓ | — | — | — | ✓ | — |

## Catalog / auth

| Topic | Producers | Notification | Order | Catalog | Search | Analytics | Recommendation |
| --- | --- | --- | --- | --- | --- | --- | --- |
| `user.registered` | Auth | ✓ | — | — | — | ✓ | — |
| `product.*` / `category.*` / `stock.changed` | Catalog | — | ✓ snapshots | — | ✓ | — | ✓ |

## Search analytics

| Topic | Producers | Notification | Order | Catalog | Search | Analytics | Recommendation |
| --- | --- | --- | --- | --- | --- | --- | --- |
| `search.performed` | Search | — | — | — | — | ✓ | — |

Update this table when `consume_topics` / `topics` configs change.