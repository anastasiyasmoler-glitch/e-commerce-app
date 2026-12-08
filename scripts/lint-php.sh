#!/usr/bin/env sh
# TOOL-14: run Pint then PHPStan on every Laravel service (do not stop the PHPStan
# pass when an earlier service fails Pint in the chained npm script).
set -eu

ROOT="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
SERVICES="auth catalog notification order analytics recommendation"

pint_status=0
for svc in $SERVICES; do
  printf '\n== %s: pint ==\n' "$svc"
  if ! composer --working-dir="$ROOT/$svc" run format -- --test; then
    pint_status=1
  fi
done

phpstan_status=0
for svc in $SERVICES; do
  printf '\n== %s: phpstan ==\n' "$svc"
  if ! composer --working-dir="$ROOT/$svc" phpstan; then
    phpstan_status=1
  fi
done

if [ "$pint_status" -ne 0 ] || [ "$phpstan_status" -ne 0 ]; then
  exit 1
fi