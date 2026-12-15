<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Data\NotificationHistoryFilters;
use App\Models\NotificationLog;
use App\Repositories\Contracts\NotificationLogRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use MongoDB\Driver\Exception\BulkWriteException;

class MongoNotificationLogRepository implements NotificationLogRepositoryInterface
{
    public function createPending(string $event, string $channel, string $recipient, array $payload, string $dedupeKey): NotificationLog
    {
        $existing = $this->findInFlightOrSentByDedupeKey($dedupeKey);
        if ($existing !== null) {
            return $existing;
        }

        try {
            return NotificationLog::query()->create([
                'event' => $event,
                'channel' => $channel,
                'recipient' => $recipient,
                'payload' => $payload,
                'dedupe_key' => $dedupeKey,
                'status' => NotificationLog::STATUS_PENDING,
                'attempts' => 0,
                'error_message' => null,
                'is_dlq' => false,
                'sent_at' => null,
            ]);
        } catch (BulkWriteException $exception) {
            if ($exception->getCode() === 11000) {
                $existing = $this->findInFlightOrSentByDedupeKey($dedupeKey);
                if ($existing !== null) {
                    return $existing;
                }
            }

            throw $exception;
        }
    }

    public function findById(string $id): ?NotificationLog
    {
        return NotificationLog::query()->find($id);
    }

    public function findInFlightOrSentByDedupeKey(string $dedupeKey): ?NotificationLog
    {
        return NotificationLog::query()
            ->where('dedupe_key', $dedupeKey)
            ->whereIn('status', [NotificationLog::STATUS_PENDING, NotificationLog::STATUS_SENT])
            ->orderByDesc('created_at')
            ->first();
    }

    public function listLatest(): Collection
    {
        return $this->listFiltered(new NotificationHistoryFilters);
    }

    public function listFiltered(NotificationHistoryFilters $filters): Collection
    {
        return $this->applyHistoryFilters(NotificationLog::query(), $filters)
            ->orderByDesc('created_at')
            ->get();
    }

    public function paginateFiltered(NotificationHistoryFilters $filters): LengthAwarePaginator
    {
        $page = max(1, $filters->page);
        $perPage = min(100, max(1, $filters->perPage));

        return $this->applyHistoryFilters(NotificationLog::query(), $filters)
            ->orderByDesc('created_at')
            ->paginate(perPage: $perPage, page: $page);
    }

    /**
     * @param  Builder<NotificationLog>  $query
     * @return Builder<NotificationLog>
     */
    private function applyHistoryFilters(Builder $query, NotificationHistoryFilters $filters): Builder
    {
        if ($filters->status !== null) {
            $query->where('status', $filters->status);
        }

        if ($filters->channel !== null && $filters->channel !== '') {
            $query->where('channel', $filters->channel);
        }

        if ($filters->recipient !== null && $filters->recipient !== '') {
            $escaped = addcslashes($filters->recipient, '%_\\');
            $query->where('recipient', 'like', '%'.$escaped.'%');
        }

        if ($filters->from !== null && $filters->from !== '') {
            $query->where('created_at', '>=', Carbon::parse($filters->from)->startOfDay());
        }

        if ($filters->to !== null && $filters->to !== '') {
            $query->where('created_at', '<=', Carbon::parse($filters->to)->endOfDay());
        }

        return $query;
    }

    public function markSent(NotificationLog $log): NotificationLog
    {
        $log->status = NotificationLog::STATUS_SENT;
        $log->sent_at = now();
        $log->error_message = null;
        $log->is_dlq = false;
        $log->save();

        return $log;
    }

    public function markFailed(NotificationLog $log, string $errorMessage): NotificationLog
    {
        $log->status = NotificationLog::STATUS_FAILED;
        $log->attempts = (int) $log->attempts + 1;
        $log->error_message = $errorMessage;
        $log->save();

        return $log;
    }

    public function markDlq(NotificationLog $log): NotificationLog
    {
        $log->status = NotificationLog::STATUS_FAILED;
        $log->is_dlq = true;
        $log->save();

        return $log;
    }

    public function noteDlqPublishFailure(NotificationLog $log, string $errorMessage): NotificationLog
    {
        $log->error_message = $errorMessage;
        $log->save();

        return $log;
    }

    public function resetForReplay(NotificationLog $log): NotificationLog
    {
        $log->status = NotificationLog::STATUS_PENDING;
        $log->is_dlq = false;
        $log->error_message = null;
        $log->attempts = 0;
        $log->sent_at = null;
        $log->save();

        return $log;
    }
}
