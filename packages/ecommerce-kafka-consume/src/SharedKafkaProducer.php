<?php

namespace Ecommerce\KafkaConsume;

use longlang\phpkafka\Producer\Producer;
use longlang\phpkafka\Producer\ProducerConfig;
use longlang\phpkafka\Sasl\PlainSasl;
use RuntimeException;

final class SharedKafkaProducer
{
    /** @var array<string, Producer> */
    private static array $instances = [];

    /**
     * @param  array<string, mixed>  $kafkaConfig
     */
    public function __construct(
        private readonly array $kafkaConfig,
    ) {}

    public function send(string $topic, string $value, string $key): void
    {
        self::connection($this->kafkaConfig)->send($topic, $value, $key);
    }

    public static function closeAll(): void
    {
        foreach (self::$instances as $producer) {
            $producer->close();
        }

        self::$instances = [];
    }

    /**
     * @param  array<string, mixed>  $kafkaConfig
     */
    private static function connection(array $kafkaConfig): Producer
    {
        $fingerprint = self::fingerprint($kafkaConfig);

        if (! isset(self::$instances[$fingerprint])) {
            self::$instances[$fingerprint] = self::buildProducer($kafkaConfig);
        }

        return self::$instances[$fingerprint];
    }

    /**
     * @param  array<string, mixed>  $kafkaConfig
     */
    private static function buildProducer(array $kafkaConfig): Producer
    {
        $config = new ProducerConfig;
        $config->setBootstrapServer((string) ($kafkaConfig['brokers'] ?? 'kafka:9092'));
        $config->setUpdateBrokers(true);
        $config->setAcks(-1);

        $producer = $kafkaConfig['producer'] ?? [];

        if (is_array($producer)) {
            if (array_key_exists('connect_timeout', $producer)) {
                $config->setConnectTimeout((float) $producer['connect_timeout']);
            }

            if (array_key_exists('send_timeout', $producer)) {
                $config->setSendTimeout((float) $producer['send_timeout']);
            }

            if (array_key_exists('recv_timeout', $producer)) {
                $config->setRecvTimeout((float) $producer['recv_timeout']);
            }

            if (array_key_exists('produce_retry', $producer)) {
                $config->setProduceRetry((int) $producer['produce_retry']);
            }

            if (array_key_exists('produce_retry_sleep', $producer)) {
                $config->setProduceRetrySleep((float) $producer['produce_retry_sleep']);
            }
        }

        $sasl = $kafkaConfig['sasl'] ?? [];

        if (is_array($sasl) && ($sasl['enabled'] ?? false)) {
            $username = (string) ($sasl['username'] ?? '');
            $password = (string) ($sasl['password'] ?? '');

            if ($username === '' || $password === '') {
                throw new RuntimeException('Kafka SASL is enabled but credentials are missing for producer publish.');
            }

            $config->setSasl([
                'username' => $username,
                'password' => $password,
                'type' => PlainSasl::class,
            ]);
        }

        return new Producer($config);
    }

    /**
     * @param  array<string, mixed>  $kafkaConfig
     */
    private static function fingerprint(array $kafkaConfig): string
    {
        $producer = is_array($kafkaConfig['producer'] ?? null) ? $kafkaConfig['producer'] : [];
        $sasl = is_array($kafkaConfig['sasl'] ?? null) ? $kafkaConfig['sasl'] : [];

        return hash('xxh128', json_encode([
            'brokers' => (string) ($kafkaConfig['brokers'] ?? ''),
            'producer' => $producer,
            'sasl' => $sasl,
        ], JSON_THROW_ON_ERROR));
    }
}
