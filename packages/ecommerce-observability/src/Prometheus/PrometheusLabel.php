<?php

declare(strict_types=1);

namespace Ecommerce\Observability\Prometheus;

final class PrometheusLabel
{
    public static function sanitize(string $value): string
    {
        return preg_replace('/[^A-Za-z0-9_.:-]/', '_', $value) ?? 'app';
    }
}