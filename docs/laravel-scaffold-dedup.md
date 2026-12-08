# Laravel scaffold dedup (TOOL-23)

Each backend service is its own Laravel app. Do **not** copy-paste the whole framework tree; share only documented snippets and monorepo packages.

## Drop after init (all API-only services)

- Default `User` model, `users` migration, Breeze welcome views, unused `config/cors.php` when API is gateway-only.
- Jobs/listeners left from `laravel new` that no service owns.

Order, Notification, and Analytics already redirect `/` → `/docs` and serve OpenAPI from `public/docs` — see `docs/stubs/web-docs.routes.php.stub`.

## Reuse from `packages/` (do not duplicate)

| Package | Composer name | Role |
| --- | --- | --- |
| `packages/ecommerce-kafka-consume` | `ecommerce/kafka-consume` | Reliable consumer runner, DLQ hooks |
| `packages/ecommerce-kafka-publish` | `ecommerce/kafka-publish` | Outbox / publisher helpers |
| `packages/ecommerce-gateway-trust` | `ecommerce/gateway-trust` | Gateway header trust, production guards |
| `packages/ecommerce-observability` | `ecommerce/observability` | Metrics middleware, tracer helpers |

Wire via path repositories in each service `composer.json` (same pattern as Catalog).

## New service checklist

1. Copy `docs/stubs/web-docs.routes.php.stub` into `<service>/routes/web.php` (adjust only if the service needs extra web routes, e.g. Auth OAuth).
2. Point CI at `.github/workflows/<service>.yml` mirrored from an existing Laravel service.
3. Use service-specific `docker-compose.yml` + `docker-compose.release.yml`; never commit secrets.

Full `strict_types` mass migration stays out of scope — see [php-strict-types-policy.md](php-strict-types-policy.md).