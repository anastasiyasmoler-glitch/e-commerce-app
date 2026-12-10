<?php

declare(strict_types=1);

namespace App\Contracts\Repositories;

use Carbon\CarbonImmutable;

interface EventMetricsRepositoryInterface
{
    /**
     * @return array{total: int, by_day: list<array{date: string, count: int}>}
     */
    public function userRegistrations(CarbonImmutable $from, CarbonImmutable $to): array;

    /**
     * @return array{
     *     created: int,
     *     paid: int,
     *     shipped: int,
     *     completed: int,
     *     cancelled: int,
     *     conversion_rate: float|null,
     *     completion_rate: float|null,
     *     revenue_cents: int,
     *     average_order_value_cents: int|null,
     *     currency: string|null,
     *     revenue_by_day: list<array{date: string, revenue_cents: int}>,
     *     orders_by_day: list<array{date: string, created: int, paid: int}>
     * }
     */
    public function orderFunnel(CarbonImmutable $from, CarbonImmutable $to): array;

    /**
     * @return array{
     *     total: int,
     *     top_queries: list<array{query: string, count: int}>,
     *     zero_result_total: int,
     *     zero_result_queries: list<array{query: string, count: int}>
     * }
     */
    public function searchMetrics(CarbonImmutable $from, CarbonImmutable $to): array;
}
