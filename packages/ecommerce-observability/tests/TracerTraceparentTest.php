<?php

declare(strict_types=1);

namespace Ecommerce\Observability\Tests;

use Ecommerce\Observability\Tracing\Tracer;
use PHPUnit\Framework\TestCase;

class TracerTraceparentTest extends TestCase
{
    public function test_inject_adds_traceparent_from_active_span(): void
    {
        $tracer = new Tracer();
        $traceId = str_repeat('a', 32);
        $spanId = str_repeat('b', 16);
        $tracer->extractTraceparent('00-'.$traceId.'-'.$spanId.'-01');
        $tracer->startSpan('kafka.consume');

        $payload = $tracer->inject(['event' => 'order.created']);

        $this->assertArrayHasKey('traceparent', $payload);
        $this->assertStringStartsWith('00-'.$traceId.'-', $payload['traceparent']);
        $this->assertNotSame('00-'.$traceId.'-'.$spanId.'-01', $payload['traceparent']);
    }

    public function test_invalid_traceparent_is_ignored(): void
    {
        $tracer = new Tracer();
        $tracer->extractTraceparent('not-a-w3c-header');

        $this->assertSame(['x' => 1], $tracer->inject(['x' => 1]));
    }
}