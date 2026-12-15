<?php

namespace Tests\Unit;

use App\Models\OutboxMessage;
use App\Repositories\EloquentOutboxMessageRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EloquentOutboxMessageRepositoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_mark_failed_sets_dead_at_when_attempts_reach_max(): void
    {
        config(['order.outbox.max_attempts' => 2]);

        $message = OutboxMessage::query()->create([
            'topic' => 'order.created',
            'payload' => ['order_id' => 1],
            'attempts' => 2,
        ]);

        $repo = new EloquentOutboxMessageRepository;
        $repo->markFailed($message, 'kafka unavailable');

        $message->refresh();
        $this->assertNotNull($message->dead_at);
        $this->assertNull($message->locked_until);
        $this->assertSame('kafka unavailable', $message->last_error);
        $this->assertNull($repo->claimPending('worker-1'));
    }

    public function test_mark_failed_backoffs_before_max_attempts(): void
    {
        config(['order.outbox.max_attempts' => 5, 'order.outbox.retry_base_seconds' => 1]);

        $message = OutboxMessage::query()->create([
            'topic' => 'order.paid',
            'payload' => ['order_id' => 2],
            'attempts' => 1,
        ]);

        $repo = new EloquentOutboxMessageRepository;
        $repo->markFailed($message, 'timeout');

        $message->refresh();
        $this->assertNull($message->dead_at);
        $this->assertNotNull($message->locked_until);
        $this->assertTrue($message->locked_until->isFuture());
    }
}
