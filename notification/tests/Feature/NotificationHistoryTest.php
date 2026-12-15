<?php

namespace Tests\Feature;

use App\Jobs\SendNotificationEmailJob;
use App\Models\NotificationLog;
use App\Repositories\Contracts\NotificationLogRepositoryInterface;
use Ecommerce\GatewayTrust\GatewayTestHeaders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Bus;
use Mockery;
use Tests\TestCase;

class NotificationHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_list_and_show_a_notification(): void
    {
        $log = $this->log();
        $this->bindLogs($log);

        $this->getJson('/api/notifications', $this->staffHeaders())
            ->assertOk()
            ->assertJsonPath('data.0.id', '507f1f77bcf86cd799439011')
            ->assertJsonPath('data.0.event', 'user.registered')
            ->assertJsonPath('data.0.recipient', 'ada@example.com')
            ->assertJsonPath('data.0.status', NotificationLog::STATUS_SENT)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 25);

        $this->getJson('/api/notifications/507f1f77bcf86cd799439011', $this->staffHeaders())
            ->assertOk()
            ->assertJsonPath('data.id', '507f1f77bcf86cd799439011')
            ->assertJsonPath('data.event', 'user.registered');
    }

    public function test_can_filter_list_by_query_parameters(): void
    {
        $log = $this->log();
        $logs = Mockery::mock(NotificationLogRepositoryInterface::class);
        $logs->shouldReceive('paginateFiltered')
            ->once()
            ->with(Mockery::on(function ($filters): bool {
                return $filters->status === NotificationLog::STATUS_SENT
                    && $filters->channel === 'email'
                    && $filters->recipient === 'ada'
                    && $filters->from === '2026-01-01'
                    && $filters->to === '2026-01-31'
                    && $filters->page === 2
                    && $filters->perPage === 10;
            }))
            ->andReturn(new LengthAwarePaginator([$log], 1, 10, 2));
        $logs->shouldReceive('findById')->andReturn(null);

        $this->app->instance(NotificationLogRepositoryInterface::class, $logs);

        $this->getJson('/api/notifications?'.http_build_query([
            'status' => 'sent',
            'channel' => 'email',
            'recipient' => 'ada',
            'from' => '2026-01-01',
            'to' => '2026-01-31',
            'page' => 2,
            'per_page' => 10,
        ]), $this->staffHeaders())
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.per_page', 10);
    }

    public function test_rejects_invalid_status_filter(): void
    {
        $this->getJson('/api/notifications?status=unknown', $this->staffHeaders())->assertUnprocessable();
    }

    public function test_list_requires_gateway_identity_headers(): void
    {
        $this->getJson('/api/notifications')->assertUnauthorized();
    }

    public function test_customer_cannot_list_notifications(): void
    {
        $this->getJson(
            '/api/notifications',
            GatewayTestHeaders::identity(9, 'buyer@example.com', 'customer'),
        )->assertForbidden();
    }

    public function test_customer_cannot_show_notification(): void
    {
        $this->bindLogs($this->log());

        $this->getJson(
            '/api/notifications/507f1f77bcf86cd799439011',
            GatewayTestHeaders::identity(9, 'buyer@example.com', 'customer'),
        )->assertForbidden();
    }

    public function test_analyst_cannot_replay_notifications(): void
    {
        $this->postJson('/api/notifications/507f1f77bcf86cd799439011/replay', [], $this->staffHeaders())
            ->assertForbidden();
    }

    public function test_receives_not_found_for_an_unknown_id(): void
    {
        $this->bindLogs($this->log());

        $this->getJson('/api/notifications/missing', $this->staffHeaders())
            ->assertNotFound();
    }

    public function test_replay_queues_job_for_dlq_notification(): void
    {
        Bus::fake();

        $log = $this->log();
        $log->forceFill([
            'status' => NotificationLog::STATUS_FAILED,
            'is_dlq' => true,
            'attempts' => 3,
            'error_message' => 'smtp down',
        ]);

        $logs = Mockery::mock(NotificationLogRepositoryInterface::class);
        $logs->shouldReceive('findById')
            ->with('507f1f77bcf86cd799439011')
            ->andReturn($log);
        $logs->shouldReceive('resetForReplay')
            ->once()
            ->with($log)
            ->andReturnUsing(function (NotificationLog $entry): NotificationLog {
                $entry->forceFill([
                    'status' => NotificationLog::STATUS_PENDING,
                    'is_dlq' => false,
                    'attempts' => 0,
                    'error_message' => null,
                ]);

                return $entry;
            });

        $this->app->instance(NotificationLogRepositoryInterface::class, $logs);

        $this->postJson('/api/notifications/507f1f77bcf86cd799439011/replay', [], $this->adminHeaders())
            ->assertAccepted()
            ->assertJsonPath('message', 'Notification replay queued.')
            ->assertJsonPath('data.status', NotificationLog::STATUS_PENDING)
            ->assertJsonPath('data.is_dlq', false);

        Bus::assertDispatched(
            SendNotificationEmailJob::class,
            fn (SendNotificationEmailJob $job): bool => $job->notificationLogId === '507f1f77bcf86cd799439011'
                && $job->skipDlqPublish === true,
        );
    }

    public function test_replay_rejects_non_dlq_notification(): void
    {
        $log = $this->log();
        $this->bindLogs($log);

        $this->postJson('/api/notifications/507f1f77bcf86cd799439011/replay', [], $this->adminHeaders())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Only notifications moved to DLQ can be replayed.');
    }

    public function test_replay_returns_not_found_for_unknown_id(): void
    {
        $logs = Mockery::mock(NotificationLogRepositoryInterface::class);
        $logs->shouldReceive('findById')->andReturn(null);
        $this->app->instance(NotificationLogRepositoryInterface::class, $logs);

        $this->postJson('/api/notifications/missing/replay', [], $this->adminHeaders())->assertNotFound();
    }

    /**
     * @return array<string, string>
     */
    private function staffHeaders(): array
    {
        return GatewayTestHeaders::identity(1, 'analyst@example.com', 'analyst');
    }

    /**
     * @return array<string, string>
     */
    private function adminHeaders(): array
    {
        return GatewayTestHeaders::identity(2, 'admin@example.com', 'admin');
    }

    private function log(): NotificationLog
    {
        $log = new NotificationLog;
        $log->forceFill([
            '_id' => '507f1f77bcf86cd799439011',
            'event' => 'user.registered',
            'channel' => 'email',
            'recipient' => 'ada@example.com',
            'payload' => ['event' => 'user.registered'],
            'status' => NotificationLog::STATUS_SENT,
            'attempts' => 1,
            'error_message' => null,
            'is_dlq' => false,
            'sent_at' => null,
        ]);

        return $log;
    }

    private function bindLogs(NotificationLog $log): void
    {
        $logs = Mockery::mock(NotificationLogRepositoryInterface::class);
        $logs->shouldReceive('paginateFiltered')->andReturn(new LengthAwarePaginator([$log], 1, 25, 1));
        $logs->shouldReceive('findById')->andReturnUsing(
            fn (string $id): ?NotificationLog => $id === (string) $log->getKey() ? $log : null,
        );

        $this->app->instance(NotificationLogRepositoryInterface::class, $logs);
    }
}
