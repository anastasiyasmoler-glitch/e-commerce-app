#!/usr/bin/env sh
# Install Go toolchain under ~/.local/go for local `go test` / `gofmt` (no root).
set -eu

GO_VERSION="${GO_VERSION:-1.23.6}"
ARCH="$(uname -m)"
case "$ARCH" in
  x86_64) GO_ARCH=amd64 ;;
  aarch64|arm64) GO_ARCH=arm64 ;;
  *)
    echo "Unsupported architecture: $ARCH" >&2
    exit 1
    ;;
esac

INSTALL_ROOT="${HOME}/.local"
GO_DIR="${INSTALL_ROOT}/go"
TARBALL="go${GO_VERSION}.linux-${GO_ARCH}.tar.gz"
URL="https://go.dev/dl/${TARBALL}"
TMP="${TMPDIR:-/tmp}/${TARBALL}"

mkdir -p "${INSTALL_ROOT}"
curl -fsSL -o "${TMP}" "${URL}"
rm -rf "${GO_DIR}"
tar -C "${INSTALL_ROOT}" -xzf "${TMP}"
rm -f "${TMP}"

echo "Go ${GO_VERSION} installed at ${GO_DIR}"
"${GO_DIR}/bin/go" version
echo ""
echo "Add to your shell profile:"
echo "  export PATH=\"\${HOME}/.local/go/bin:\${PATH}\""