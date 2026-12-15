# Architecture

## Context

```mermaid
flowchart LR
  KF[(Kafka)]
  N[Notification]
  M[(MongoDB)]
  MH[Mailhog/SMTP]

  KF -->|user.registered, order.*| N
  N --> M
  N --> MH
  AD[Admin SPA] -->|GET /api/notifications| N
```

## Processing pipeline

```mermaid
flowchart TB
  C[Consumer] --> D[NotificationDispatchService]
  D --> SMTP[Mail send]
  D --> LOG[MongoDB log]
  D -->|failure after retries| DLQ[notifications.dlq]
```

## REST flow

```mermaid
sequenceDiagram
  participant Client
  participant GW as Auth gateway
  participant API as Notification API

  Client->>GW: GET /api/notifications + JWT
  GW->>GW: Validate JWT
  GW->>API: Forward with X-Auth-User-* headers
  API->>API: TrustGatewayUser middleware
  API-->>Client: JSON history
```

Notification does not call Auth `GET /me` per history request; staff identity arrives from gateway-injected headers (`TrustGatewayUser`).

## Runtime

```mermaid
flowchart TB
  nginx[Nginx :8443] --> back[Laravel]
  back --> mongo[(MongoDB)]
  back --> mail[Mailhog]
  consumer[consumer worker] --> back
  consumer --> kafka[(Kafka)]
  kafka --- net[microservices-net]
```
