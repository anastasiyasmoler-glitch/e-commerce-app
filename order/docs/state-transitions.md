# Order status transitions

Source of truth: `App\Support\OrderTransitionPolicy`. Repository methods reject any edge not listed here.

| From | To |
| --- | --- |
| `created` | `stock_reserved`, `cancelled` |
| `stock_reserved` | `payment_pending`, `cancelled` |
| `payment_pending` | `paid`, `cancelled` |
| `paid` | `confirmed`, `cancelled` (admin) |
| `confirmed` | `shipped`, `cancelled` (admin) |
| `shipped` | `completed` |
| `payment_failed` | `payment_pending`, `paid`, `cancelled` |
| `cancelled` | _(terminal)_ |
| `completed` | _(terminal)_ |

Compensations (Kafka, not always a status change):

- Cancel or expiry before payment → `stock.release_requested`
- Payment confirmed → `stock.commit_requested`
- Admin cancel after payment → refund job + `stock.release_requested`