<?php

namespace Tests\Feature;

use App\Jobs\ReindexFromProjectionsJob;
use Ecommerce\GatewayTrust\GatewayTestHeaders;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ReindexEndpointTest extends TestCase
{
    public function test_reindex_requires_gateway_identity_headers(): void
    {
        $this->postJson('/recommendations/reindex')->assertUnauthorized();
    }

    public function test_customer_cannot_reindex(): void
    {
        $this->postJson('/recommendations/reindex', [], $this->customerHeaders())
            ->assertForbidden();
    }

    public function test_analyst_cannot_reindex(): void
    {
        $this->postJson('/recommendations/reindex', [], GatewayTestHeaders::identity(2, 'analyst@example.com', 'analyst'))
            ->assertForbidden();
    }

    public function test_admin_can_trigger_reindex(): void
    {
        Queue::fake();

        $this->postJson('/recommendations/reindex', [], $this->adminHeaders())
            ->assertAccepted()
            ->assertJsonPath('data.status', 'queued')
            ->assertJsonPath('data.store_id', null);

        Queue::assertPushed(ReindexFromProjectionsJob::class, function (ReindexFromProjectionsJob $job): bool {
            return $job->storeId === null;
        });
    }

    public function test_admin_can_pass_store_id_filter_to_reindex(): void
    {
        Queue::fake();

        $this->postJson('/recommendations/reindex', ['store_id' => 3], $this->adminHeaders())
            ->assertAccepted()
            ->assertJsonPath('data.status', 'queued')
            ->assertJsonPath('data.store_id', 3);

        Queue::assertPushed(ReindexFromProjectionsJob::class, function (ReindexFromProjectionsJob $job): bool {
            return $job->storeId === 3;
        });
    }

    /**
     * @return array<string, string>
     */
    private function customerHeaders(): array
    {
        return GatewayTestHeaders::identity(5, 'buyer@example.com', 'customer');
    }

    /**
     * @return array<string, string>
     */
    private function adminHeaders(): array
    {
        return GatewayTestHeaders::identity(1, 'admin@example.com', 'admin');
    }
}
