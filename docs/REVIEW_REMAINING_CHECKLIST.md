# Review remediation — what is still open

Branch: `fix/review-findings-remediation` vs `main` @ `32283d4` (246 IDs in `REVIEW_FINDINGS_5.md`).

**Legend:** ✅ done on branch (code or CI) · 🟡 partial · ⬜ not done · 📋 tracker still says open but branch likely fixed — verify in PR

## Already closed on branch (tracker often still "open")

- 🔴 MESS/SAGA money/stock/kafka: manual commit, DLQ, refunds, expire, webhook, email, gateway trust, ports release
- 🔴 SECU Filament/gateway/notification API
- SEAR indexing batch: `is_published`, rate limit, timeouts, golangci, catalog_version (commits `4c9bca5`, `d61c321`)
- FRON auth/checkout: refresh, idempotency, cart/store, Google callback (`237c0d9`, `48a71ff`)
- RECO chat/Qdrant/embed dedupe (`0ad1081`)
- CATA observers/Filament partial (`6eaaab6`, `b86082e`, `f9f712c`)
- ORDE exceptions, state-transitions doc, webhook tests (`6eaaab6`, `eb834a5`)
- TOOL composer audit in CI, PHPStan reco/analytics (`52b1d31`, `ecd69f6`)

## ⬜ / 🟡 Still to do (priority order)

### P0 — behavior / security

- [ ] 🟡 **SAGA-22** — explicit saga entity / unified `transitionTo()` (not only `OrderTransitionPolicy` doc)
- [ ] 🟡 **X-SAGA-1** — `markPaymentFailed` must no-op when order already terminal (paid/cancelled)
- [ ] 🟡 **X-SAGA-2** — checkout retry when `GET /payment` 404 in `payment_pending`
- [ ] 🟡 **MESS-31** — notification: atomic Mongo log + job (verify after `b969a40`)
- [ ] 🟡 **ORDE-11–13** — notification DLQ atomicity, list pagination/indexes
- [ ] 🟡 **X-FRON-2** — refresh rotation vs multi-tab (auth refresh store)
- [ ] 🟡 **SECU-5/16/17** — MinIO methods, gateway CORS/cookie, Filament `?token=`
- [ ] 🟡 **RECO-2 / X-RECO-2** — reco nginx certs on deploy; versioned projection ingest

### P1 — product / API

- [ ] 🟡 **CATA-16** — API Resources, pagination meta (public `available` done in `3f28230`)
- [ ] 🟡 **CATA-12** — FK guards category/product cross-store (partial observer)
- [ ] ⬜ **ORDE-19–20** — scaffold cleanup order/notification (not full restructure)
- [ ] 📋 **SEAR-4–9** — verify in code; close docs if done
- [ ] ⬜ **X-SEAR-1** — verify empty `attributes` (may be fixed in indexing tests)

### P2 — frontend / admin

- [ ] 📋 **FRON-1,4–9,15** — verify vs `237c0d9` / `48a71ff`
- [ ] ⬜ **FRON-10, FRON-3** — admin orders UX, Filament token in URL
- [ ] ⬜ **FRON-19** — admin analytics dashboard keys/currency
- [ ] ⬜ **FRON-12,18,21,24** — CI vitest, code-split, dedupe components
- [ ] ⬜ **FRON-13** — SPA in gateway compose / Deployer (stub Dockerfiles exist)

### P3 — infra / tooling

- [ ] 🟡 **TOOL-3–5,4,7–9** — deploy.php, release env, vendor volumes, restart policies
- [ ] 🟡 **MESS-22–23** — Kafka volume doc; shared `ecommerce-kafka-publish` package
- [ ] ⬜ **TOOL-13** — pre-push ClickHouse TRUNCATE guard
- [ ] ⬜ **TOOL-16–18,21–25** — strict_types (mass), CI hygiene, docker hygiene, seed JPEGs
- [ ] 🟡 **TOOL-20** — metrics/tracer dedupe (6 copies)
- [ ] ⬜ **RECO-24** — analytics scaffold removal (User, welcome, SQLite jobs)

### P4 — docs / tests only

- [ ] 🟡 **MESS-30, SAGA-28, ORDE-26, FRON-23** — partly done (`6eaaab6`, `216cc2b`); sync OpenAPI/README
- [ ] ⬜ **SAGA-27, ORDE-27, RECO-25** — more consumer/contract/failure tests
- [ ] ⬜ **SEAR-20, SEAR-19** — tests + layering refactor (large)

## Out of scope for “one sprint”

- Full **TOOL-16** strict_types across 6 Laravel apps
- Full **SEAR-19** OpenSearch client rewrite
- Complete **Deployer** zero-downtime redesign

Update this file when closing IDs; do not trust agent-store `REVIEW_ALL_246_BUGS_RU.md` without re-verifying HEAD.