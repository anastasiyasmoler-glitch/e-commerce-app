package kafka

import (
	"github.com/prometheus/client_golang/prometheus"
	"github.com/prometheus/client_golang/prometheus/promauto"
)

var (
	consumerMessagesTotal = promauto.NewCounterVec(prometheus.CounterOpts{
		Name: "search_kafka_consumer_messages_total",
		Help: "Kafka messages processed by the search consumer.",
	}, []string{"topic", "result"})

	consumerRetriesTotal = promauto.NewCounterVec(prometheus.CounterOpts{
		Name: "search_kafka_consumer_retries_total",
		Help: "Kafka message handler retries in the search consumer.",
	}, []string{"topic"})
)
