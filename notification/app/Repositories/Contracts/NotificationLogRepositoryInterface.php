<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Data\NotificationHistoryFilters;
use App\Models\NotificationLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface NotificationLogRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function createPending(string $event, string $channel, string $recipient, array $payload, string $dedupeKey): NotificationLog;

    public function findById(string $id): ?NotificationLog;

    public function findInFlightOrSentByDedupeKey(string $dedupeKey): ?NotificationLog;

    /**
     * @return Collection<int, NotificationLog>
     */
    public function listLatest(): Collection;

    /**
     * @return Collection<int, NotificationLog>
     */
    public function listFiltered(NotificationHistoryFilters $filters): Collection;

    /**
     * @return LengthAwarePaginator<int, NotificationLog>
     */
    public function paginateFiltered(NotificationHistoryFilters $filters): LengthAwarePaginator;

    public function markSent(NotificationLog $log): NotificationLog;

    public function markFailed(NotificationLog $log, string $errorMessage): NotificationLog;

    public function markDlq(NotificationLog $log): NotificationLog;

    public function noteDlqPublishFailure(NotificationLog $log, string $errorMessage): NotificationLog;

    public function resetForReplay(NotificationLog $log): NotificationLog;
}
