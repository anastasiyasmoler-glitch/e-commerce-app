# SPA production images (stub)

Storefront and Admin SPAs can be built as static nginx images without changing the Laravel deploy pipeline.

## Build

```bash
docker build -t e-commerce-frontend:latest \
  --build-arg VITE_AUTH_URL=https://your-gateway.example \
  frontend

docker build -t e-commerce-admin:latest \
  --build-arg VITE_AUTH_URL=https://your-gateway.example \
  admin
```

## Run (smoke)

```bash
docker run --rm -p 8080:80 e-commerce-frontend:latest
docker run --rm -p 8081:80 e-commerce-admin:latest
```

Point `VITE_AUTH_URL` at the Auth gateway HTTPS origin. Extend Auth nginx CORS for your production SPA hostnames (see `.env.deploy.example`).

Full VM orchestration (Compose service names, TLS in front of nginx) is TBD; this stub unblocks image build and static hosting.