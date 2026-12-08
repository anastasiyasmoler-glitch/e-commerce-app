# Gateway security (dev nginx)

Auth’s nginx (`docker/nginx/nginx.conf`) is the HTTPS entry point for SPAs and service proxies. Production should keep the same patterns: allow-listed CORS, redacted access logs, read-only public object storage, and Filament without JWT in query strings.

## SECU-16 — CORS and refresh cookie

Nginx `map $http_origin $cors_allow_origin` (`auth/docker/nginx/nginx.conf`) allow-lists **exact** dev origins only:

| `Origin` header | `$cors_allow_origin` |
|---|---|
| `http://localhost:5173` | echoed back |
| `http://localhost:5174` | echoed back |
| `https://localhost:5173` | echoed back |
| `https://localhost:5174` | echoed back |
| anything else | empty (no `Access-Control-Allow-Origin`) |

API proxy locations add `Access-Control-Allow-Credentials: true` only when the map is non-empty, so arbitrary sites cannot use credentialed cross-origin calls against the gateway. Refresh cookies are issued by Auth Laravel (`RefreshTokenCookie`); gateway proxy paths do not widen cookie scope beyond Auth routes.

For production, add storefront/admin hostnames to the same `map` (see root `.env.deploy.example`).

## SECU-5 — MinIO via `/product-images/`

Public product images are proxied to `catalog-minio:9000` under `location ^~ /product-images/`:

- `limit_except GET HEAD { deny all; }` — no PUT/POST/DELETE on the gateway origin.
- Response headers: `Content-Security-Policy`, `X-Content-Type-Options: nosniff`.

Uploads use Filament/Catalog APIs, not the public bucket path. Rotate MinIO credentials via catalog `.env` / release overlay; do not rely on compose defaults in production.

## SECU-17 — Filament without `?token=`

Legacy links could pass `?token=` into `/catalog-admin`; nginx still maps `$arg_token` for `_auth_admin`, but **Admin SPA** must not generate such URLs.

Preferred flow:

1. `POST /api/catalog/catalog-admin/gateway-login` with `Authorization: Bearer <access>`.
2. Redirect or assign to `/catalog-admin` (no query string).

Access logs use `gateway_redacted` format (`$uri` only, no query string) to avoid persisting any remaining `?token=` requests.

## Multi-tab refresh (X-FRON-2, server side)

Refresh rotation uses Redis replay keys (`auth:refresh:replay:*`) for a short grace window (`AUTH_REFRESH_ROTATION_GRACE_SECONDS`, default 30s) so a second tab can reuse the same rotated pair. SPAs coordinate a single in-flight `/refresh` via `BroadcastChannel` + `navigator.locks` (see `frontend` / `admin` `src/lib/auth/sessionSync.ts`).