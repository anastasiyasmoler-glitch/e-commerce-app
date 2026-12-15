<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\NotificationHistoryFilters;
use App\Models\NotificationLog;
use App\Repositories\Contracts\NotificationLogRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class NotificationHistoryService
{
    public function __construct(
        private NotificationLogRepositoryInterface $logs,
    ) {}

    /**
     * @return LengthAwarePaginator<int, NotificationLog>
     */
    public function list(NotificationHistoryFilters $filters): LengthAwarePaginator
    {
        return $this->logs->paginateFiltered($filters);
    }

    public function find(string $id): ?NotificationLog
    {
        return $this->logs->findById($id);
    }
}
