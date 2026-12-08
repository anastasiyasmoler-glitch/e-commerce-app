<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;
use App\Repositories\Contracts\OrderRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class OrderReadService
{
    public function __construct(
        private readonly OrderRepositoryInterface $orders,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Order>
     */
    public function listForViewer(
        int $viewerUserId,
        bool $canViewAll,
        int $page,
        int $perPage,
        ?string $status = null,
    ): LengthAwarePaginator {
        $scopeUserId = $canViewAll ? null : $viewerUserId;

        return $this->orders->paginate($scopeUserId, $page, $perPage, $status);
    }

    public function findForViewer(int $viewerUserId, bool $canViewAll, int $orderId): ?Order
    {
        $order = $this->orders->findById($orderId);

        if ($order === null) {
            return null;
        }

        if (! $canViewAll && $order->user_id !== $viewerUserId) {
            return null;
        }

        return $order;
    }
}
