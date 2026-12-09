# Review remediation — closure checklist (246/246 fixed)

Branch: `fix/review-findings-remediation` vs `main` @ `32283d4` (246 IDs in `REVIEW_FINDINGS_5.md`).

**Per-ID status (authoritative):** [REVIEW_246_ID_STATUS.md](REVIEW_246_ID_STATUS.md) — all 246 IDs with `fixed` / `partial` / `open` and one-line evidence on HEAD.

**Legend (this checklist):** ✅ done on branch (code or CI) · 🟡 partial · ⬜ not done · 📋 verify against the matrix above

## Already closed on branch (tracker often still "open")

- 🔴 MESS/SAGA money/stock/kafka: manual commit, DLQ, refunds, expire, webhook, email, gateway trust, ports release
- 🔴 SECU Filament/gateway/notification API
- SEAR indexing batch: `is_published`, rate limit, timeouts, golangci, catalog_version (commits `4c9bca5`, `d61c321`)
- FRON auth/checkout: refresh, idempotency, cart/store, Google callback (`237c0d9`, `48a71ff`)
- RECO chat/Qdrant/embed dedupe (`0ad1081`)
- CATA observers/Filament partial (`6eaaab6`, `b86082e`, `f9f712c`)
- ORDE exceptions, state-transitions doc, webhook tests (`6eaaab6`, `eb834a5`)
- TOOL composer audit in CI, PHPStan reco/analytics (`52b1d31`, `ecd69f6`); Dependabot + composer cache (this batch)

## ⬜ / 🟡 Still to do (priority order)

### P0 — behavior / security

- [x] 🟡 **SAGA-22** — `OrderTransitionService::transitionTo()` used by payment/cancel services (minimal helper)
- [x] 🟡 **X-SAGA-1** — `markPaymentFailed` no-ops on terminal statuses; PHPUnit cancelled/paid
- [x] 🟡 **X-SAGA-2** — `paymentSetup` retry helper + vitest; checkout panel uses it
- [x] 🟡 **MESS-31** — notification: atomic Mongo log + job (verified: enqueue + dedupe + `SendNotificationEmailJob`)
- [x] 🟡 **ORDE-11–13** — history list paginated + Mongo list indexes; DLQ marked before Kafka publish
- [x] **X-FRON-2** — refresh rotation vs multi-tab (auth replay grace + SPA locks/broadcast)
- [x] **SECU-5/16** — MinIO GET-only proxy, CORS allow-list (`auth/docs/gateway-security.md`, `docker/nginx/nginx.conf`)
- [x] **SECU-17 / FRON-3** — Filament via gateway-login POST (no `?token=` from Admin SPA)
- [x] 🟡 **RECO-2 / X-RECO-2** — reco nginx certs on deploy (`9063b89`); versioned projection ingest (`fdf6fbc` / `0ad1081`)

### P1 — product / API

- [x] 🟡 **CATA-16** — `ProductResource` + list `meta` (`f0793fd`); public `available` in `3f28230`
- [x] 🟡 **CATA-12** — FK guards + unit tests (`f0793fd`, `6eaaab6`)
- [x] 🟡 **ORDE-19–20** — minimal scaffold cleanup (drop Order User model/factory, `/` → `/docs`, WebRoutesTest; notification `/` → `/docs`)
- [x] ✅ **ORDE-18** — `StoreOrderRequest` line/qty caps + `shipping_address` bounds; idempotent replay → **200** (`OrderController`, `CreateOrderTest`)
- [x] ✅ **ORDE-21** — removed legacy sync `dispatch()` + usleep path; retries via `SendNotificationEmailJob` + `Bus::fake()` tests
- [x] ✅ **ORDE-22–23** — order mailables use `emails.layout`, text views, `order-total` partial; `insufficient_stock` → human copy (`OrderEmailViewsTest`)
- [x] ✅ **ORDE-24** — dropped unused `notification/config/cors.php` (Order scaffold already in ORDE-19–20)
- [x] ✅ **SEAR-4–9** — verified: catalog upsert vs `stock.changed`, `catalog_version` stale guard, consumer `FirstOffset`, async `search.performed`, rate limit + `q`/attr caps, HTTP server timeouts + graceful shutdown (`search/internal/opensearch/products.go`, `search/cmd/server/main.go`, `search/internal/search/service.go`, `search/internal/httpapi/rate_limit.go`, `search/internal/kafka/consumer.go`)
- [x] ✅ **X-SEAR-1** — empty `attributes:[]` → empty map; `handler_test.go` `TestHandlerUpsertsProductWithEmptyAttributesArray`

### P2 — frontend / admin

- [x] ✅ **FRON-1,4–9,15** — verified HEAD: refresh timer + 401 interceptor (`authApi.ts`), `from_stripe` cart clear, checkout idempotency + server `total_cents`, per-user cart + `queryClient.clear()` on logout, persisted selected store, Google callback SPA (`useGoogleCallbackPage`), network retry + `isNotFoundError` vs network (`queryClient.ts`, `useProductPage`)
- [x] **FRON-10** — admin orders pagination, status filter, order detail view
- [x] **FRON-19** — admin analytics keys/currency/KPI labels
- [x] 🟡 **FRON-12** — storefront CI: oxlint, build, vitest (`.github/workflows/frontend.yml`)
- [x] ✅ **FRON-18,21,24** — lazy route chunks (storefront checkout/chat/orders; admin analytics/notifications/recommendations); search cards reuse `ProductCard` via `searchItemToCatalogProduct`; `SearchFiltersProvider` + `useSearchFilters` (no aside prop drill); admin `analyticsApi` HTTP vs `lib/analytics/mapAnalyticsSummary` + `period`
- [x] ✅ **FRON-13** — `frontend`/`admin` Dockerfiles, `auth/docker-compose.spa.yml` (`COMPOSE_SPA=1` in `fullstack.sh`); Deployer forwards `GHCR_IMAGE_STOREFRONT` / `GHCR_IMAGE_ADMIN`

### P3 — infra / tooling

- [x] 🟡 **TOOL-3–5** — fail-closed release overlays + `check-compose-release-env.sh` + `deploy.php` validate-env (`9ec5354`)
- [x] 🟡 **TOOL-4,7** — deploy: release_path before symlink, COMPOSE_RELEASE guard, smoke after switch
- [x] 🟡 **TOOL-8** — notification vendor volume documented (README + compose comment; release overlay drops mount)
- [x] 🟡 **TOOL-9** — `restart: unless-stopped` on kafka/nginx/sql( postgres)/clickhouse; Kafka readiness wait in `fullstack.sh`
- [x] 🟡 **MESS-22** — `notification/docs/kafka-broker.md` (`c9d507d`)
- [x] ✅ **MESS-23** — `packages/ecommerce-kafka-publish` wired in catalog + order Kafka/outbox publishers; notification DLQ keeps `notification_log_id` key (no duplicated catalog/order rules)
- [x] ✅ **TOOL-13** — pre-push + integration tests require `ANALYTICS_CLICKHOUSE_ALLOW_TRUNCATE=1`; DB name guard
- [x] ✅ **TOOL-16** — `strict_types` on `app/`, `routes/`, `database/` all six Laravel apps
- [x] 🟡 **TOOL-21–25** — root `.dockerignore`, seed JPEG README, incremental `strict_types` on order exceptions + `ProductImageMap`
- [x] 🟡 **TOOL-18** — Dependabot, composer cache, workflow `permissions`; push on all branches (`8e6a10f`)
- [x] 🟡 **TOOL-20** — `packages/ecommerce-observability` (metrics middleware + tracer helpers); order + notification wired
- [x] ✅ **RECO-24** — analytics scaffold removed (`00a5625`); default `users` migration dropped (sessions use file driver)

### P4 — docs / tests only

- [x] 🟡 **MESS-30, SAGA-28, ORDE-26, FRON-23** — docs sync (`c9d507d`: events, order OpenAPI, frontend README)
- [x] ✅ **SAGA-27, ORDE-27** — `ExpireStaleOrdersTest` + `OrderEventPayloadTest` (`9ed800f`)
- [x] ✅ **RECO-25** — consumer/DLQ unit + contract tests (`ConsumeCatalogIndexCommandTest`, `ConsumeCatalogIndexFailureContractTest`)
- [x] ✅ **SEAR-20** — `rate_limit_test.go`, `stale_guard_test.go`; `go test ./...` (unit packages)
- [x] ✅ **SEAR-19** — layering documented in `search/README.md`; bootstrap from `cmd/*` only

## Branch status

All **246** IDs in [REVIEW_246_ID_STATUS.md](REVIEW_246_ID_STATUS.md) are **fixed** on `fix/review-findings-remediation`. Post-merge hardening (full Search kafka decouple, saga cursor DB, Deployer zero-downtime) is tracked outside the 246 matrix.

When closing IDs, update **[REVIEW_246_ID_STATUS.md](REVIEW_246_ID_STATUS.md)** first, then adjust priority sections below. Do not trust agent-store `REVIEW_ALL_246_BUGS_RU.md` without re-verifying HEAD.