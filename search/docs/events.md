# Kafka events

Monorepo topic map: [docs/kafka-event-matrix.md](../../docs/kafka-event-matrix.md).

Consumer group: configured via environment (see `internal/config`). Worker: `cmd/consumer`.

## New consumer groups and offsets

When a group has **no committed offset**, the Search worker starts at **`FirstOffset`** (`KAFKA_START_OFFSET=first`, default). That matches PHP consumers (beginning of the log) and replays catalog facts so the OpenSearch index can catch up after the first deploy, a group rename, or lost offsets. Set `KAFKA_START_OFFSET=last` only if you intentionally want to skip historical catalog events (not recommended for storefront search).

Re-indexing is **idempotent** (upsert by product id). For a partially empty index after an outage, prefer bringing the consumer back with `first` or run catalog republish; see `search/README.md`.

## Consumed topics

| Topic | Action |
| --- | --- |
| `product.created` | Index product document |
| `product.updated` | Update document |
| `product.deleted` | Remove document |
| `product.published` | Set `is_published` true on the document |
| `product.unpublished` | Set `is_published` false (document may remain for admin/history; search API filters unpublished) |
| `category.created` | Index category metadata |
| `category.updated` | Update category |
| `category.deleted` | Remove category facets |
| `stock.changed` | Update availability fields |

Documents are stored in the OpenSearch `products` index.

## Published topics

### `search.performed`

Emitted **asynchronously** after the search API returns (goroutine, 3 s publish timeout). The Kafka writer uses `RequireOne` acks and does not block the HTTP response on broker latency.

Indexing ignores drafts: `product.created` / `product.updated` with `is_published: false` remove the document (same as `product.unpublished`). Storefront queries filter unpublished products.

```json
{
  "query": "desk",
  "filters": { "store_id": "1", "category_id": ["2"] },
  "result_count": 15,
  "timestamp": "2026-10-29T12:00:00Z"
}
```

| Field | Type | Description |
| --- | --- | --- |
| `query` | string | Search text |
| `filters` | object | Applied filters (omitted keys mean no filter); see below |
| `result_count` | integer | Total hits for the query (not page size) |
| `timestamp` | string (RFC3339) | UTC time |

`filters` mirrors `GET /search` query params via `internal/search/params.go` (`FiltersMap`):

| Key | Type | When set |
| --- | --- | --- |
| `store_id` | string | Store filter (optional on the API) |
| `category_id` | string array | One or more category ids |
| `available` | boolean | In-stock filter |
| `price_min`, `price_max` | integer | Price range (cents) |
| `attributes` | object | `attr.*` filters as string map |

## Message format

UTF-8 JSON record values on consume and publish.
