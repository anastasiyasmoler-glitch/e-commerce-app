# Catalog testing (CATA-26)

## SQLite in-memory (default)

`phpunit.xml` sets `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:` so unit and feature tests run fast without Docker Postgres. This is intentional for CI and local pre-push hooks.

## What SQLite covers

- Domain services, observers, Kafka payload builders, Filament validation helpers, and HTTP feature tests that use `RefreshDatabase`.

## Postgres / integration

For behaviour that depends on Postgres-specific features (heavy JSON, concurrent transactions), use the service compose stack and manual or integration jobs documented in `catalog/README.md`. Do not require Postgres for default `composer test`.