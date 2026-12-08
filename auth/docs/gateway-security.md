# Gateway security (dev nginx)

Auth’s nginx (`docker/nginx/nginx.conf`) is the HTTPS entry point for SPAs and service proxies. Production should keep the same patterns: allow-listed CORS, redacted access logs, read-only public object storage, and Filament without JWT in query strings.

## SECU-16 — CORS and refresh cookie

- `map $http_origin $cors_allow_origin` reflects **only** configured dev origins (`localhost:5173`, `localhost:5174`). Unknown origins get no `Access-Control-Allow-Origin` (empty map value).
- API locations set `Access-Control-Allow-Credentials: true` only together with that map, so arbitrary sites cannot use credentialed cross-origin calls against the gateway.
- Refresh cookies are issued by Auth Laravel (`RefreshTokenCookie`); gateway proxy paths do not widen cookie scope beyond Auth routes.

Extend the origin `map` for production SPA hostnames (see root `.env.deploy.example`).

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