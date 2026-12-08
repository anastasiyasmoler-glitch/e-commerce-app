#!/usr/bin/env sh
set -eu

ROOT="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
MODE="${1:-test}"

CACHED_TOOLCHAIN_GO="${ROOT}/.go-path/pkg/mod/golang.org/toolchain@v0.0.1-go1.24.0.linux-amd64/bin/go"
if [ -x "${CACHED_TOOLCHAIN_GO}" ]; then
  export GOMODCACHE="${ROOT}/.go-path/pkg/mod"
  export PATH="$(dirname "${CACHED_TOOLCHAIN_GO}"):${PATH}"
elif [ -x "${HOME}/.local/go/bin/go" ]; then
  export PATH="${HOME}/.local/go/bin:${PATH}"
fi

run_local() {
  cd "${ROOT}/search"
  case "$MODE" in
    lint)
      test -z "$(gofmt -l .)" && go vet ./...
      ;;
    test)
      go test ./... -count=1
      ;;
    *)
      echo "Usage: $0 [lint|test]" >&2
      exit 1
      ;;
  esac
}

if command -v go >/dev/null 2>&1; then
  run_local
  exit 0
fi

if command -v docker >/dev/null 2>&1; then
  case "$MODE" in
    lint)
      docker run --rm -v "${ROOT}/search:/src" -v go-mod-cache:/go/pkg/mod -w /src golang:1.24 \
        sh -c 'test -z "$(gofmt -l .)" && go vet ./...'
      ;;
    test)
      docker run --rm -v "${ROOT}/search:/src" -v go-mod-cache:/go/pkg/mod -w /src golang:1.24 \
        go test ./... -count=1
      ;;
  esac
  exit 0
fi

echo "Go not found. Run: sh scripts/setup-go.sh" >&2
exit 1