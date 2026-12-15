package kafka

import (
	"os"
	"strings"

	"github.com/segmentio/kafka-go"
	"github.com/segmentio/kafka-go/sasl/plain"
)

func kafkaTransport() *kafka.Transport {
	if strings.EqualFold(strings.TrimSpace(os.Getenv("KAFKA_SASL_ENABLED")), "true") {
		username := strings.TrimSpace(os.Getenv("KAFKA_SASL_USERNAME"))
		password := os.Getenv("KAFKA_SASL_PASSWORD")
		if username != "" && password != "" {
			return &kafka.Transport{
				SASL: plain.Mechanism{
					Username: username,
					Password: password,
				},
			}
		}
	}

	return &kafka.Transport{}
}
