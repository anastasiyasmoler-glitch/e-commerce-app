# Development TLS certificates (nginx)

Private keys and certificates for service nginx **must not** be committed. Each Laravel/Go service keeps only `docker/nginx/certs/.gitkeep` in git; `*.pem` and `*.key` are listed in `.gitignore`.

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