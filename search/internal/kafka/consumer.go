package kafka

import (
	"context"
	"log/slog"
	"os"
	"strings"
	"time"

	"github.com/segmentio/kafka-go"
	"github.com/segmentio/kafka-go/sasl/plain"
)

type MessageHandler func(ctx context.Context, topic string, payload []byte) error

type Consumer struct {
	reader *kafka.Reader
}

func NewConsumer(brokers string, groupID string, topics []string) *Consumer {
	return NewConsumerWithOffset(brokers, groupID, topics, kafka.FirstOffset)
}

// NewConsumerWithOffset sets StartOffset for new consumer groups (integration tests use FirstOffset).
func NewConsumerWithOffset(brokers string, groupID string, topics []string, startOffset int64) *Consumer {
	brokerList := splitBrokers(brokers)
	dialer := kafkaDialer()
	return &Consumer{
		reader: kafka.NewReader(kafka.ReaderConfig{
			Brokers:     brokerList,
			GroupID:     groupID,
			GroupTopics: topics,
			StartOffset: startOffset,
			MinBytes:    1,
			MaxBytes:    10e6,
			MaxWait:     500 * time.Millisecond,
			Dialer:      dialer,
		}),
	}
}

func kafkaDialer() *kafka.Dialer {
	if strings.EqualFold(strings.TrimSpace(os.Getenv("KAFKA_SASL_ENABLED")), "true") {
		username := strings.TrimSpace(os.Getenv("KAFKA_SASL_USERNAME"))
		password := os.Getenv("KAFKA_SASL_PASSWORD")
		if username != "" && password != "" {
			return &kafka.Dialer{
				SASLMechanism: plain.Mechanism{
					Username: username,
					Password: password,
				},
			}
		}
	}

	return &kafka.Dialer{}
}

func (c *Consumer) Run(ctx context.Context, handle MessageHandler) error {
	for {
		if ctx.Err() != nil {
			return ctx.Err()
		}

		message, err := c.reader.FetchMessage(ctx)
		if err != nil {
			return err
		}

		backoff := 500 * time.Millisecond
		for {
			err := handle(ctx, message.Topic, message.Value)
			if err == nil {
				if commitErr := c.reader.CommitMessages(ctx, message); commitErr != nil {
					slog.Error("kafka commit failed", "topic", message.Topic, "err", commitErr)
				}
				break
			}

			slog.Error("kafka message handling failed, will retry", "topic", message.Topic, "err", err)
			if ctx.Err() != nil {
				return ctx.Err()
			}

			time.Sleep(backoff)
			if backoff < 30*time.Second {
				backoff *= 2
			}
		}
	}
}

func (c *Consumer) Close() error {
	return c.reader.Close()
}

func splitBrokers(brokers string) []string {
	parts := strings.Split(brokers, ",")
	out := make([]string, 0, len(parts))
	for _, part := range parts {
		trimmed := strings.TrimSpace(part)
		if trimmed != "" {
			out = append(out, trimmed)
		}
	}

	if len(out) == 0 {
		return []string{"kafka:9092"}
	}

	return out
}
