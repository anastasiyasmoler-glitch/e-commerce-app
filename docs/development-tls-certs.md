# Development TLS certificates (nginx)

Private keys and certificates for service nginx **must not** be committed. Each backend service keeps only `docker/nginx/certs/.gitkeep` in git (Auth, Notification, Catalog, Order, Search, Analytics, Recommendation); `*.pem` and `*.key` are listed in `.gitignore`. If a key was committed historically, remove it with `git rm --cached` and regenerate locally — never commit `localhost.key` / `localhost.pem`.

## Generate locally

From a service directory (example: Auth):

```bash
sh docker/nginx/generate-certs.sh
```

The script writes `docker/nginx/certs/localhost.pem` and `localhost.key`. Docker nginx images also run the same script on container start when files are missing (`docker/nginx/Dockerfile` entrypoint).

## Host bind-mount vs image certs

- **Default compose:** nginx generates or uses certs inside the container; no host private keys required.
- **Release overlays** that bind-mount `docker/nginx/certs` (for example Recommendation) expect you to run `generate-certs.sh` on the host **before** deploy, or rely on the container entrypoint on first start.

Never copy production CA-signed keys into the repository.

## Rotation (SECU-22)

Dev certs are self-signed and safe to delete anytime. For a host bind-mount or release overlay:

1. Stop the service nginx container (or the whole stack).
2. Remove `docker/nginx/certs/localhost.pem` and `localhost.key` on the host (or let the container entrypoint regenerate on empty dir).
3. Run `sh docker/nginx/generate-certs.sh` from that service directory, or start nginx once so `docker/nginx/Dockerfile` entrypoint creates new files.
4. Restart nginx; browsers will warn until you trust the new self-signed cert.

Production: issue certs from your CA or secret store (Vault, ACM, cert-manager). Mount read-only at runtime; rotate on CA schedule without committing material. After rotation, reload nginx (`nginx -s reload`) so workers pick up the new `ssl_certificate` paths.