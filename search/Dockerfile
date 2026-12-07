# syntax=docker/dockerfile:1

FROM golang:1.23.4-alpine AS build

RUN apk add --no-cache ca-certificates git

WORKDIR /src

COPY go.mod go.sum ./
RUN go mod download

COPY . .

ARG TARGETARCH=amd64
RUN CGO_ENABLED=0 GOOS=linux GOARCH=${TARGETARCH} go build -trimpath -ldflags="-s -w" -o /out/search-server ./cmd/server \
    && CGO_ENABLED=0 GOOS=linux GOARCH=${TARGETARCH} go build -trimpath -ldflags="-s -w" -o /out/search-consumer ./cmd/consumer

FROM alpine:3.21

RUN apk add --no-cache ca-certificates wget

WORKDIR /app

COPY --from=build /out/search-server /app/search-server
COPY --from=build /out/search-consumer /app/search-consumer
COPY docs/openapi.yaml /app/docs/openapi.yaml

RUN adduser -D -H -u 10001 appuser \
    && chown -R appuser:appuser /app

USER appuser

EXPOSE 8080

CMD ["/app/search-server"]