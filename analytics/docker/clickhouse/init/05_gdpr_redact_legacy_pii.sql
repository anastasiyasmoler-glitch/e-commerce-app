-- MESS-21: redact plaintext email/name in historical events_raw payloads.
-- Safe on empty DB (no matching rows). Run manually on existing volumes; see docs/clickhouse-migrations.md.

INSERT INTO analytics.events_raw (event_id, topic, payload, occurred_at)
SELECT
    event_id,
    topic,
    replaceRegexpAll(
        replaceRegexpAll(
            payload,
            '"email"\\s*:\\s*"([^"\\\\]*(\\\\.[^"\\\\]*)*)"',
            concat(
                '"email_hash":"',
                lower(hex(SHA256(lowerUTF8(JSONExtractString(payload, 'email'))))),
                '"'
            )
        ),
        '"name"\\s*:\\s*"([^"\\\\]*(\\\\.[^"\\\\]*)*)"',
        concat(
            '"name_hash":"',
            lower(hex(SHA256(lowerUTF8(trimBoth(JSONExtractString(payload, 'name')))))),
            '"'
        )
    ) AS payload,
    occurred_at
FROM analytics.events_raw
WHERE JSONHas(payload, 'email') OR JSONHas(payload, 'name');
