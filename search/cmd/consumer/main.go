package main

import (
	"context"
	"log/slog"
	"net/http"
	"os"
	"os/signal"
	"strings"
	"syscall"
	"time"

	"github.com/prometheus/client_golang/prometheus/promhttp"

	"github.com/anastasiyasmoler-glitch/e-commerce-app/search/internal/config"
	"github.com/anastasiyasmoler-glitch/e-commerce-app/search/internal/indexing"
	"github.com/anastasiyasmoler-glitch/e-commerce-app/search/internal/kafka"
	"github.com/anastasiyasmoler-glitch/e-commerce-app/search/internal/opensearch"
	kafkago "github.com/segmentio/kafka-go"
)

func main() {
	slog.SetDefault(slog.New(slog.NewJSONHandler(os.Stdout, nil)))

	cfg, err := config.Load()
	if err != nil {
		slog.Error("config failed", "err", err)
		os.Exit(1)
	}

	osClient := opensearch.NewClient(cfg.OpenSearchURL)
	bootstrapCtx, cancelBootstrap := context.WithTimeout(context.Background(), 30*time.Second)
	defer cancelBootstrap()

	if err := osClient.EnsureProductsIndex(bootstrapCtx); err != nil {
		slog.Error("opensearch products index bootstrap failed", "err", err)
		os.Exit(1)
	}
	if err := osClient.EnsureCategoriesIndex(bootstrapCtx); err != nil {
		slog.Error("opensearch categories index bootstrap failed", "err", err)
		os.Exit(1)
	}

	handler := indexing.NewHandler(osClient, osClient)
	startOffset := kafkago.FirstOffset
	if cfg.KafkaStartOffset == "last" {
		startOffset = kafkago.LastOffset
	}
	consumer := kafka.NewConsumerWithOffset(
		cfg.KafkaBrokers,
		cfg.KafkaConsumerGroup,
		config.KafkaConsumeTopicsFromEnv(),
		startOffset,
	)

	if metricsAddr := strings.TrimSpace(os.Getenv("METRICS_ADDR")); metricsAddr != "" {
		go func() {
			mux := http.NewServeMux()
			mux.Handle("/metrics", promhttp.Handler())
			slog.Info("consumer metrics listening", "addr", metricsAddr)
			if err := http.ListenAndServe(metricsAddr, mux); err != nil && err != http.ErrServerClosed {
				slog.Error("consumer metrics server failed", "err", err)
			}
		}()
	}

	ctx, stop := signal.NotifyContext(context.Background(), syscall.SIGINT, syscall.SIGTERM)
	defer stop()

	slog.Info("search consumer started",
		"brokers", cfg.KafkaBrokers,
		"group", cfg.KafkaConsumerGroup,
		"topics", config.KafkaConsumeTopicsFromEnv(),
	)

	if err := consumer.Run(ctx, handler.Handle); err != nil && ctx.Err() == nil {
		slog.Error("consumer stopped", "err", err)
		os.Exit(1)
	}

	_ = consumer.Close()
}
