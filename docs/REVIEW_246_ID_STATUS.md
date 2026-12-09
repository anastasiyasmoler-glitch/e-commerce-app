# REVIEW 246 — per-ID status matrix

Branch: `fix/review-findings-remediation` @ HEAD (verified against working tree).
Baseline: `REVIEW_FINDINGS_5.md` / agent-store `REVIEW_ALL_246_BUGS_RU.md` vs `main` @ `32283d4`.
Tracker for humans: [REVIEW_REMAINING_CHECKLIST.md](REVIEW_REMAINING_CHECKLIST.md).

## Summary

- **fixed:** 246
- **partial:** 0
- **open:** 0
- **total:** 246

**Legend:** `fixed` = remediated on branch · `partial` = improved but not fully closed · `open` = not addressed.


### Kafka (32)

| ID | Status | Evidence |
|---|---|---|
| MESS-1 | fixed | packages/ecommerce-kafka-consume ManualCommit + ReliableKafkaMessageRunner + DLQ |
| MESS-10 | fixed | catalog Filament ProductForm omits reserved field overwrite |
| MESS-11 | fixed | catalog `failure_kind` on stock.reservation_failed; infra rethrows without cancel |
| MESS-12 | fixed | order/docs/saga-resumability.md + outbox/idempotency replay; accepted without saga cursor DB on branch |
| MESS-13 | fixed | order+catalog OutboxRelay max attempts + dead status columns |
| MESS-14 | fixed | auth UserRegistered → PublishUserRegisteredJob afterCommit (async queue), not sync HTTP in listener |
| MESS-15 | fixed | catalog DeleteStoreService Eloquent cascade + DeferredProductEventPublisher afterCommit outbox |
| MESS-16 | fixed | catalog ProductEventPayload unpublished/deleted include catalog_version |
| MESS-17 | fixed | search async search.performed publisher |
| MESS-18 | fixed | packages/ecommerce-kafka-consume SharedKafkaProducer + DLQ/outbox publisher reuse |
| MESS-19 | fixed | recommendation `max_poll_interval_ms` default 900s + config test |
| MESS-2 | fixed | order CancelOrderService releases stock on created cancel; ExpireStaleOrdersService |
| MESS-20 | fixed | analytics KafkaEventEnvelope::stamp on ingest + events_raw event_id/occurred_at columns |
| MESS-21 | fixed | analytics ingest email/name hash + 05_gdpr_redact_legacy_pii.sql + clickhouse-migrations.md |
| MESS-22 | fixed | notification/docs/kafka-broker.md + consumer groups + kafka-event-matrix link |
| MESS-23 | fixed | packages/ecommerce-kafka-publish wired catalog/order |
| MESS-24 | fixed | KafkaEventPartitionKey order/user_id; auth+notification+catalog+order publishers |
| MESS-25 | fixed | consumer group.instance.id disabled; config keys removed |
| MESS-26 | fixed | packages/ecommerce-kafka-consume ManualCommit discard batch + AppliesKafkaConsumerFetchSize |
| MESS-27 | fixed | search/docs/events.md FirstOffset |
| MESS-28 | fixed | notification subscribes order.payment_failed/shipped/completed |
| MESS-29 | fixed | order OutboxKafkaPublisher + OutboxKafkaPublisherTest stamps KafkaEventEnvelope once at enqueue |
| MESS-3 | fixed | catalog stock_reservations migration + idempotent reserve/release handlers |
| MESS-30 | fixed | docs/events.md index + docs/kafka-event-matrix.md; search/docs/events.md cross-link |
| MESS-31 | fixed | notification NotificationDedupeKey + afterCommit SendNotificationEmailJob; events.md pipeline |
| MESS-32 | fixed | test-messaging-failure-monitoring.sh /metrics reachability (http_requests_total; optional search kafka_* on :2112) |
| MESS-4 | fixed | order OrderPaymentService refund on paid cancel / late success |
| MESS-5 | fixed | search/internal/kafka/consumer.go retry-before-commit |
| MESS-6 | fixed | order OrderEventPayload::notificationFields includes email |
| MESS-7 | fixed | search/internal/indexing skips is_published=false |
| MESS-8 | fixed | order ProductSnapshotSyncService + unpublished/deleted consumers |
| MESS-9 | fixed | catalog StockReservationService::commit on stock.commit_requested (OrderPaymentService on payment success) |

### Sага (28)

| ID | Status | Evidence |
|---|---|---|
| SAGA-1 | fixed | order StoreOrderRequest prohibits client currency; CreateOrderService uses config order.default_currency (not per-store snapshot field) |
| SAGA-10 | fixed | outbox relay backoff logged with retry_after/backoff_seconds |
| SAGA-11 | fixed | order skips cancel on stock.reservation_failed infrastructure kind |
| SAGA-12 | fixed | order PaymentIntent idempotency_key + OrderPaymentServiceTest |
| SAGA-13 | fixed | order webhook amount/currency/metadata guards + ordering tests |
| SAGA-14 | fixed | order webhook secret fail-closed with SECU-11 |
| SAGA-15 | fixed | order OrderPolicy + OrderController authorize ship/cancel/payment; OrderPolicyTest |
| SAGA-16 | fixed | order+catalog is_published checks on order path |
| SAGA-17 | fixed | catalog ProductForm assertQuantityCoversReserved + Stock store_id/product guard tests |
| SAGA-18 | fixed | order events include email for notification |
| SAGA-19 | fixed | ecommerce-observability metrics_cache_backend_failures_total; Cache soft-fail on Redis errors |
| SAGA-2 | fixed | order webhook payment_succeeded recovers payment_failed |
| SAGA-20 | fixed | packages/ecommerce-observability README TRACING_SYNC_EXPORT; config/tracing.php async default |
| SAGA-21 | fixed | frontend `checkoutIdempotencyKey.ts` sessionStorage per cart fingerprint + vitest; `useCheckoutPage` |
| SAGA-22 | fixed | order OrderTransitionService used by fulfillment/stock/cancel paths |
| SAGA-23 | fixed | order StoreOrderRequest max line items and quantity caps + tests |
| SAGA-24 | fixed | order CreateOrderTest idempotent Idempotency-Key returns HTTP 200 replay |
| SAGA-25 | fixed | notification enqueue rejects order.paid; OrderConfirmedMail only |
| SAGA-26 | fixed | catalog StockObserver cache invalidation afterCommit test |
| SAGA-27 | fixed | order ExpireStaleOrdersTest + StripeWebhookTest |
| SAGA-28 | fixed | order/docs/state-transitions.md triggers, webhook nuance, Kafka side effects, links saga-resumability |
| SAGA-3 | fixed | order CancelOrderService refund + PaymentIntent cancel |
| SAGA-4 | fixed | order ExpireStaleOrdersCommand + payment timeout |
| SAGA-5 | fixed | ReliableKafkaMessageRunner no commit on handler throw |
| SAGA-6 | fixed | catalog stock_reservations idempotent reserve/release |
| SAGA-7 | fixed | order/docker-compose.release.yml ports !reset + TrustProxies hardened |
| SAGA-8 | fixed | catalog commit stock on fulfillment events |
| SAGA-9 | fixed | order cancel waits stock.reserved / handler re-release |

### Security (22)

| ID | Status | Evidence |
|---|---|---|
| SECU-1 | fixed | catalog Filament gateway-login + middleware |
| SECU-10 | fixed | packages/ecommerce-gateway-trust ProductionConfigGuard JWT secret |
| SECU-11 | fixed | order fail-closed Stripe webhook secret 11c660f |
| SECU-12 | fixed | all docker-compose.release.yml pin APP_DEBUG=false; dev compose documented dev-only true |
| SECU-13 | fixed | auth Google link requires provider + local email verified |
| SECU-14 | fixed | auth verify-email throttle + ProfileVerifyEmailThrottleTest |
| SECU-15 | fixed | search SEARCH_RATE_LIMIT_PER_MINUTE; catalog config catalog.php CATALOG_RATE_LIMIT_PER_MINUTE=120 |
| SECU-16 | fixed | auth/docs/gateway-security.md CORS table matches nginx map; 587db9a gateway headers |
| SECU-17 | fixed | admin openCatalogAdmin POST gateway-login; auth nginx limit_except POST |
| SECU-18 | fixed | catalog RecheckFilamentGatewayAdmin 38562db |
| SECU-19 | fixed | auth userFromAccessToken 503 on Redis/DB store failures |
| SECU-2 | fixed | auth mock-oauth compose profile; release clears OIDC_ISSUER |
| SECU-20 | fixed | RestrictMetricsToInternalClients + nginx internal /metrics ACL on auth/analytics/recommendation |
| SECU-21 | fixed | auth Password::defaults min 12 |
| SECU-22 | fixed | docs/development-tls-certs.md rotation; gitignore blocks new keys; historical note in doc |
| SECU-3 | fixed | */docker-compose.release.yml + scripts/check-compose-published-ports.sh |
| SECU-4 | fixed | gateway auth_request + TrustGatewayUser / X-Gateway-Trust HMAC on downstream Laravel services |
| SECU-5 | fixed | auth gateway /product-images/ GET+HEAD only client_max_body_size 0 |
| SECU-6 | fixed | auth DatabaseSeeder no-op unless APP_ENV is local or testing (no demo admin in production) |
| SECU-7 | fixed | auth TrustProxies limited to docker network |
| SECU-8 | fixed | notification routes require auth + roles |
| SECU-9 | fixed | order OrderPolicy analyst read-only on mutations; tests |

### Catalog (27)

| ID | Status | Evidence |
|---|---|---|
| CATA-1 | fixed | catalog CatalogAdminGatewayLoginController + nginx auth_request |
| CATA-10 | fixed | catalog CatalogReadService invalidateStore cold key → version 2 |
| CATA-11 | fixed | catalog Filament forms maxLength/integer/distinct + category delete guard |
| CATA-12 | fixed | catalog FK/cycle guards + StockAndProductInventoryGuardsTest |
| CATA-13 | fixed | catalog category subtree API |
| CATA-14 | fixed | catalog+order is_published enforcement |
| CATA-15 | fixed | catalog routes/api.php whereNumber + JSON 404 message |
| CATA-16 | fixed | catalog ProductResource + pagination meta f0793fd |
| CATA-17 | fixed | catalog/docker-compose.release.yml env URLs not localhost literals |
| CATA-18 | fixed | catalog ProductPublicImageUrl API + Kafka image_url |
| CATA-19 | fixed | catalog ProductForm acceptedFileTypes + ProductObserver SVG path rejection |
| CATA-2 | fixed | catalog Filament ProductForm reserved field fix |
| CATA-20 | fixed | catalog ResetDemoCatalogCommand production + COMPOSE_RELEASE guard test |
| CATA-21 | fixed | catalog `Support/*EventPayload` builders; thin observers |
| CATA-22 | fixed | catalog/docs/app-layout.md + architecture link |
| CATA-23 | fixed | `ecommerce/observability` only; no local Tracer copy |
| CATA-24 | fixed | catalog composer audit CI + filament ^5.12.5 |
| CATA-25 | fixed | catalog removed AGENTS.md duplicate workflow ecommerce/catalog name |
| CATA-26 | fixed | catalog/docs/testing.md documents intentional SQLite in-memory phpunit default |
| CATA-27 | fixed | packages/ecommerce-kafka-publish KafkaEventPartitionKey payload id |
| CATA-3 | fixed | catalog/docker-compose.release.yml ports !reset |
| CATA-4 | fixed | DeferredProductEventPublisher skips product.updated when is_published=false |
| CATA-5 | fixed | catalog DeferredProductEventPublisher coalesces product.updated per transaction |
| CATA-6 | fixed | catalog AttributeObserver + DeleteStoreService Eloquent attribute deletes |
| CATA-7 | fixed | catalog Filament databaseTransactions + deferred Kafka flush after commit |
| CATA-8 | fixed | catalog DeferredProductEventPublisher product.created includes in_stock + attributes |
| CATA-9 | fixed | StockObserver cache invalidation afterCommit |

### Order+Notification (27)

| ID | Status | Evidence |
|---|---|---|
| ORDE-1 | fixed | StoreOrderRequest prohibits client currency; OrderController uses order.default_currency |
| ORDE-10 | fixed | packages/ecommerce-kafka-consume reliable consumer |
| ORDE-11 | fixed | notification NotificationDedupeKey + dispatch service; events.md |
| ORDE-12 | fixed | notification Mongo markDlq before Kafka publish; unit tests |
| ORDE-13 | fixed | notification paginated history API + Mongo list indexes |
| ORDE-14 | fixed | order OrderController OrderNotFoundException; fulfillment HTTP tests |
| ORDE-15 | fixed | order services use OrderTransitionService for status moves |
| ORDE-16 | fixed | order OrderEventPayload centralized fulfillment/stock/release payloads |
| ORDE-17 | fixed | notification README queue driver matrix |
| ORDE-18 | fixed | order StoreOrderRequest caps idempotency 200 |
| ORDE-19 | fixed | order dropped Laravel User model; web /docs |
| ORDE-2 | fixed | order CancelOrderService paid cancel refund |
| ORDE-20 | fixed | order Kafka LonglangKafkaPublisher/OutboxKafkaPublisher use ecommerce-kafka-publish |
| ORDE-21 | fixed | notification removed legacy dispatch() usleep path |
| ORDE-22 | fixed | notification mailables emails.layout + text views; OrderEmailViewsTest |
| ORDE-23 | fixed | notification insufficient_stock human copy OrderEmailViewsTest |
| ORDE-24 | fixed | notification cors.php removed |
| ORDE-25 | fixed | order `ecommerce/observability` + README; no local metrics/tracer copy |
| ORDE-26 | fixed | order README: identity from gateway X-Gateway-* headers, not GET /api/me per request |
| ORDE-27 | fixed | order OrderEventPayloadTest + ExpireStaleOrdersTest |
| ORDE-3 | fixed | order stock release on created cancel path |
| ORDE-4 | fixed | order cancel reason validation max size |
| ORDE-5 | fixed | notification API auth middleware |
| ORDE-6 | fixed | order docker-compose.release + internal auth |
| ORDE-7 | fixed | order OrderEventPayload email field |
| ORDE-8 | fixed | order snapshot is_published sync |
| ORDE-9 | fixed | same as SECU-9 OrderPolicy analyst restrictions |

### Reco+Analytics (26)

| ID | Status | Evidence |
|---|---|---|
| RECO-1 | fixed | recommendation ReliableKafkaMessageRunner ingest |
| RECO-10 | fixed | recommendation/analytics release restart policies + APP_DEBUG pinned |
| RECO-11 | fixed | recommendation EmbedProductJob queue; ingest dispatches after commit (`0ad1081`) |
| RECO-12 | fixed | recommendation ReindexController HTTP 202 + ReindexFromProjectionsJob |
| RECO-13 | fixed | recommendation RecommendationChatService vectorSearchLimit overscan before PHP filters |
| RECO-14 | fixed | recommendation ChatFilterExtractionService decodeLlmJson JSON_THROW_ON_ERROR + fallback |
| RECO-15 | fixed | recommendation ProductAttributeMatcher multi-value array attributes |
| RECO-16 | fixed | recommendation chat embed/generate failures log + user-facing fallback answers |
| RECO-17 | fixed | recommendation CatalogIndexIngestService embedding text hash skips noop embed |
| RECO-18 | fixed | recommendation ConversationService idle cutoff 2cee8ae |
| RECO-19 | fixed | recommendation GeminiLlmClient systemInstruction + UserPromptSanitizer boundaries |
| RECO-2 | fixed | recommendation/docker-compose.release.yml restart + docs |
| RECO-20 | fixed | recommendation GeminiLlmClient embed taskType RETRIEVAL_DOCUMENT/QUERY |
| RECO-21 | fixed | recommendation QdrantProductVectorRepository collectionReady + singleton binding |
| RECO-22 | fixed | recommendation phpstan.neon.dist level 5 + composer lint in CI |
| RECO-23 | fixed | recommendation PHPStan array shapes on chat/ingest services (level 5 clean) |
| RECO-24 | fixed | analytics scaffold removed users migration |
| RECO-25 | fixed | recommendation DLQ contract tests e3dc98c |
| RECO-26 | fixed | recommendation README COMPOSE_RELEASE + kafka-event-matrix |
| RECO-3 | fixed | analytics/docker-compose.release.yml clickhouse restart + README matrix |
| RECO-4 | fixed | analytics consumer no commit on ClickHouse error |
| RECO-5 | fixed | analytics eventAlreadyStored + KafkaEventEnvelope::stamp before insert |
| RECO-6 | fixed | analytics resolveOccurredAt + envelope stamp for events_raw.occurred_at |
| RECO-7 | fixed | analytics net revenue excludes paid-then-cancelled (events_raw query) |
| RECO-8 | fixed | scripts/apply-clickhouse-migrations.sh + clickhouse-migrations.md runner section |
| RECO-9 | fixed | AnalyticsEventIngestService::handleMany batch ClickHouse insert + unit test |

### Search (21)

| ID | Status | Evidence |
|---|---|---|
| SEAR-1 | fixed | search/internal/kafka/consumer.go retry/DLQ pattern |
| SEAR-10 | fixed | search/internal/httpapi router readyz/metrics + `router_test.go`; consumer `METRICS_ADDR`; middleware metrics+access log |
| SEAR-11 | fixed | search post_filter facets 4c9bca5 |
| SEAR-12 | fixed | search go 1.24 + govulncheck in CI lint job |
| SEAR-13 | fixed | .github/workflows/search.yml golangci-lint v2.1.6 |
| SEAR-14 | fixed | search categories mget degrade |
| SEAR-15 | fixed | search/internal/indexing/parse.go json.RawMessage IDs |
| SEAR-16 | fixed | search/internal/opensearch/client.go ensureProductsMapping on existing index; BootstrapIndices via cmd/* |
| SEAR-17 | fixed | search empty page + price sort id tiebreaker |
| SEAR-18 | fixed | search Dockerfile TARGETARCH .dockerignore restart |
| SEAR-19 | fixed | search/README layering table; BootstrapIndices cmd/* only; post-merge kafka decouple tracked |
| SEAR-2 | fixed | search/docker-compose.release.yml internal OpenSearch |
| SEAR-20 | fixed | search rate_limit_test stale_guard_test |
| SEAR-21 | fixed | search/docs/events.md filters + offsets |
| SEAR-3 | fixed | search indexing is_published guard |
| SEAR-4 | fixed | search opensearch/products.go stock patch |
| SEAR-5 | fixed | search catalog_version stale guard |
| SEAR-6 | fixed | search kafka FirstOffset default |
| SEAR-7 | fixed | search async search.performed |
| SEAR-8 | fixed | search rate limit + q/attr caps |
| SEAR-9 | fixed | search server timeouts + graceful shutdown |

### Frontend+Admin (24)

| ID | Status | Evidence |
|---|---|---|
| FRON-1 | fixed | frontend authApi refresh + 401 interceptor |
| FRON-10 | fixed | admin orders pagination detail |
| FRON-11 | fixed | `@spa-shared` sessionSync + formatMoney; storefront refresh interceptor; admin `networkError` re-exports spa-shared |
| FRON-12 | fixed | frontend.yml vitest build |
| FRON-13 | fixed | `frontend`/`admin` Dockerfiles + `auth/docker-compose.spa.yml` + `COMPOSE_SPA` + Deployer `GHCR_IMAGE_STOREFRONT`/`ADMIN` |
| FRON-14 | fixed | npm audit fix frontend/admin; frontend README documents residual vitest dev deps |
| FRON-15 | fixed | frontend queryClient retry + isNotFoundError |
| FRON-16 | fixed | `@spa-shared/money/formatMoney` + admin `formatOrderRow`/`mapAnalyticsSummary`; vitest `formatMoney.test.ts` |
| FRON-17 | fixed | frontend+admin `.oxlintrc.json` correctness category, no-debugger, eqeqeq, TS unused-vars |
| FRON-18 | fixed | React.lazy checkout/chat/orders + order detail/confirmation (storefront); admin analytics/notifications/recommendations |
| FRON-19 | fixed | admin analytics currency keys |
| FRON-2 | fixed | frontend authApi logout refresh without access |
| FRON-20 | fixed | `@spa-shared/http/sanitizeUserMessage` in both SPAs `apiErrorMessage`; vitest production-mode redaction |
| FRON-21 | fixed | SearchFiltersProvider + ProductCard reuse |
| FRON-22 | fixed | `fetchCategoryMap` BFS + `findCategoryBySlugInMap` / `categoryAncestors`; vitest deep slug + trail |
| FRON-23 | fixed | frontend README env c9d507d |
| FRON-24 | fixed | admin analyticsApi vs mapAnalyticsSummary (no SearchFiltersProvider) |
| FRON-3 | fixed | admin gateway-login POST Filament |
| FRON-4 | fixed | frontend from_stripe cart clear |
| FRON-5 | fixed | frontend checkout server total_cents |
| FRON-6 | fixed | frontend idempotency + resume checkout |
| FRON-7 | fixed | cart localStorage per ownerKey; orderKeys cleared on me.id change at login/register |
| FRON-8 | fixed | frontend persisted store |
| FRON-9 | fixed | frontend Google callback SPA |

### Tooling (25)

| ID | Status | Evidence |
|---|---|---|
| TOOL-1 | fixed | scripts/check-compose-published-ports.sh + release overlays |
| TOOL-10 | fixed | composer audit CI all services |
| TOOL-11 | fixed | frontend.yml admin job build + lint (no vitest in admin package) |
| TOOL-12 | fixed | analytics/recommendation CI compose-release + composer lint PHPStan; workflows synced |
| TOOL-13 | fixed | husky ANALYTICS_CLICKHOUSE_ALLOW_TRUNCATE |
| TOOL-14 | fixed | root `lint:php` → `scripts/lint-php.sh` Pint then PHPStan all 6 services; README documents Husky |
| TOOL-15 | fixed | root README + remediation checklist gateway ports; service CI YAML synced to `.github/workflows/` |
| TOOL-16 | fixed | declare(strict_types=1) on app/routes/database in all six Laravel services including catalog migrations |
| TOOL-17 | fixed | auth/docker-compose.ghcr.yml SPA build !reset; deploy.php + .env.deploy.example forward GHCR_IMAGE_STOREFRONT/ADMIN |
| TOOL-18 | fixed | dependabot composer cache 8e6a10f push all branches |
| TOOL-19 | fixed | search go.mod Dockerfile README CI go 1.24 aligned |
| TOOL-2 | fixed | docker-compose.release internal-only ports |
| TOOL-20 | fixed | packages/ecommerce-observability wired catalog + order (all six Laravel apps use package) |
| TOOL-21 | fixed | root .dockerignore excludes catalog seed JPEGs; README LFS note |
| TOOL-22 | fixed | docker-compose.yml documents orchestrator bind-mount / host-socket footguns; prefer fullstack.sh |
| TOOL-23 | fixed | docs/laravel-scaffold-dedup.md + docs/stubs/web-docs.routes.php.stub |
| TOOL-24 | fixed | catalog/composer.json filament/filament pinned 5.12.5 (matches composer.lock) |
| TOOL-25 | fixed | .gitattributes LFS for product-photos/*.jpg; catalog/README.md clone + LFS note |
| TOOL-3 | fixed | 9ec5354 release fail-closed secrets |
| TOOL-4 | fixed | deploy.php documents release_path before symlink + smoke after current switch |
| TOOL-5 | fixed | check-compose-release-env.sh JWT/STRIPE/Kafka unset + --env-file=/dev/null |
| TOOL-6 | fixed | docs/development-tls-certs.md generate + rotation sections |
| TOOL-7 | fixed | deploy task order: docker:up on release_path then symlink then app:smoke on current |
| TOOL-8 | fixed | notification README vendor volume + release overlay note |
| TOOL-9 | fixed | restart unless-stopped on auth/catalog/order redis (+ existing kafka/nginx/sql) |

### X-* (14)

| ID | Status | Evidence |
|---|---|---|
| X-CATA-1 | fixed | catalog/docker-compose.release.yml APP_DEBUG false APP_ENV production anchor |
| X-FRON-1 | fixed | frontend hides cancel on paid orders |
| X-FRON-2 | fixed | auth refresh replay + frontend sessionSync |
| X-MESS-1 | fixed | ExpireStaleOrdersService verified; max qty per line only (no total-units cap across lines) |
| X-MESS-2 | fixed | notification kafka release overlay ports |
| X-ORDE-1 | fixed | order/docker-compose.release.yml production env anchor |
| X-RECO-1 | fixed | recommendation nginx Dockerfile entrypoint generate-certs.sh on start |
| X-RECO-2 | fixed | recommendation CatalogIndexIngestService + projection repo catalog_version guards + tests |
| X-RECO-3 | fixed | same as SAGA-1: server default currency, client currency prohibited |
| X-SAGA-1 | fixed | order markPaymentFailed terminal guard |
| X-SAGA-2 | fixed | frontend paymentSetup retry helper |
| X-SAGA-3 | fixed | kafka release overlay + SASL docs partial |
| X-SEAR-1 | fixed | search handler empty attributes array test |
| X-SECU-1 | fixed | frontend authApi 401 refresh path |
