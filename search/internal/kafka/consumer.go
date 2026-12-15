package kafka

import (
	"context"
	"encoding/json"
	"errors"
	"io"
	"log/slog"
	"net"
	"os"
	"strconv"
	"strings"
	"time"

	"github.com/segmentio/kafka-go"
	"github.com/segmentio/kafka-go/sasl/plain"
)

const defaultConsumerMaxAttempts = 10

type MessageHandler func(ctx context.Context, topic string, payload []byte) error

type Consumer struct {
	reader      *kafka.Reader
	dlqWriter   *kafka.Writer
	maxAttempts int
}

func NewConsumer(brokers string, groupID string, topics []string) *Consumer {
	return NewConsumerWithOffset(brokers, groupID, topics, kafka.FirstOffset)
}

// NewConsumerWithOffset sets StartOffset for new consumer groups (integration tests use FirstOffset).
func NewConsumerWithOffset(brokers string, groupID string, topics []string, startOffset int64) *Consumer {
	brokerList := splitBrokers(brokers)
	dialer := kafkaDialer()
	consumer := &Consumer{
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
		maxAttempts: consumerMaxAttemptsFromEnv(),
	}

	if dlqTopic := strings.TrimSpace(os.Getenv("KAFKA_CONSUMER_DLQ_TOPIC")); dlqTopic != "" {
		consumer.dlqWriter = &kafka.Writer{
			Addr:         kafka.TCP(brokerList...),
			Topic:        dlqTopic,
			Balancer:     &kafka.LeastBytes{},
			Transport:    kafkaTransport(),
			RequiredAcks: kafka.RequireAll,
			BatchSize:    1,
			WriteTimeout: 5 * time.Second,
		}
	}

	return consumer
}

func consumerMaxAttemptsFromEnv() int {
	raw := strings.TrimSpace(os.Getenv("KAFKA_CONSUMER_MAX_ATTEMPTS"))
	if raw == "" {
		return defaultConsumerMaxAttempts
	}

	parsed, err := strconv.Atoi(raw)
	if err != nil || parsed < 1 {
		return defaultConsumerMaxAttempts
	}

	return parsed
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

func isFetchRetriable(err error) bool {
	if errors.Is(err, io.EOF) || errors.Is(err, io.ErrUnexpectedEOF) {
		return true
	}

	var netErr net.Error
	if errors.As(err, &netErr) && netErr.Timeout() {
		return true
	}

	msg := err.Error()

	return strings.Contains(msg, "EOF") ||
		strings.Contains(msg, "connection refused") ||
		strings.Contains(msg, "broken pipe") ||
		strings.Contains(msg, "use of closed network connection")
}

func (c *Consumer) Run(ctx context.Context, handle MessageHandler) error {
	for {
		if ctx.Err() != nil {
			return ctx.Err()
		}

		message, err := c.reader.FetchMessage(ctx)
		if err != nil {
			if ctx.Err() != nil {
				return ctx.Err()
			}
			if isFetchRetriable(err) {
				slog.Warn("kafka fetch failed, retrying", "err", err)
				time.Sleep(time.Second)

				continue
			}

			return err
		}

		backoff := 500 * time.Millisecond
		attempts := 0
		for {
			err := handle(ctx, message.Topic, message.Value)
			if err == nil {
				consumerMessagesTotal.WithLabelValues(message.Topic, "ok").Inc()
				if commitErr := c.reader.CommitMessages(ctx, message); commitErr != nil {
					slog.Error("kafka commit failed", "topic", message.Topic, "err", commitErr)
				}
				break
			}

			attempts++
			consumerRetriesTotal.WithLabelValues(message.Topic).Inc()
			slog.Error("kafka message handling failed, will retry",
				"topic", message.Topic, "attempt", attempts, "max_attempts", c.maxAttempts, "err", err)
			if ctx.Err() != nil {
				return ctx.Err()
			}

			if attempts >= c.maxAttempts {
				consumerMessagesTotal.WithLabelValues(message.Topic, "dlq").Inc()
				c.publishPoisonDlq(ctx, message, err)
				if commitErr := c.reader.CommitMessages(ctx, message); commitErr != nil {
					slog.Error("kafka commit failed after poison skip", "topic", message.Topic, "err", commitErr)
				}
				break
			}

			time.Sleep(backoff)
			if backoff < 30*time.Second {
				backoff *= 2
			}
		}
	}
}

func (c *Consumer) Close() error {
	if c.dlqWriter != nil {
		_ = c.dlqWriter.Close()
	}

	return c.reader.Close()
}

func (c *Consumer) publishPoisonDlq(ctx context.Context, message kafka.Message, handlerErr error) {
	if c.dlqWriter == nil {
		slog.Error("kafka poison message skipped without DLQ", "topic", message.Topic, "err", handlerErr)

		return
	}

	body, err := json.Marshal(map[string]interface{}{
		"source_topic": message.Topic,
		"partition":    message.Partition,
		"key":          string(message.Key),
		"value":        string(message.Value),
		"error":        handlerErr.Error(),
		"failed_at":    time.Now().UTC().Format(time.RFC3339),
	})
	if err != nil {
		slog.Error("kafka dlq encode failed", "topic", message.Topic, "err", err)

		return
	}

	if err := c.dlqWriter.WriteMessages(ctx, kafka.Message{
		Key:   []byte(message.Topic),
		Value: body,
	}); err != nil {
		slog.Error("kafka dlq publish failed", "topic", message.Topic, "err", err)

		return
	}

	slog.Warn("kafka poison message sent to dlq", "topic", message.Topic)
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
