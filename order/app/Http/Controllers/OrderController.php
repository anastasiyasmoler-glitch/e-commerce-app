<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Exceptions\Order\OrderNotFoundException;
use App\Http\Concerns\ResolvesGatewayUser;
use App\Http\Requests\ListOrdersRequest;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Policies\OrderPolicy;
use App\Services\CancelOrderService;
use App\Services\CreateOrderService;
use App\Services\OrderFulfillmentService;
use App\Services\OrderPaymentService;
use App\Services\OrderReadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    use ResolvesGatewayUser;

    public function __construct(
        private readonly CreateOrderService $createOrder,
        private readonly OrderReadService $orderRead,
        private readonly CancelOrderService $cancelOrder,
        private readonly OrderFulfillmentService $fulfillment,
        private readonly OrderPaymentService $payments,
    ) {}

    public function index(ListOrdersRequest $request): JsonResponse
    {
        $paginator = $this->orderRead->listForViewer(
            $this->gatewayUserId($request),
            $this->gatewayCanViewAllOrders($request),
            $request->page(),
            $request->perPage(),
            $request->statusFilter(),
        );

        return response()->json([
            'data' => $paginator->getCollection()
                ->map(fn (Order $order): array => OrderResource::toArray($order))
                ->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, int $order): JsonResponse
    {
        $model = $this->orderRead->findForViewer(
            $this->gatewayUserId($request),
            $this->gatewayCanViewAllOrders($request),
            $order,
        );

        if ($model === null) {
            throw new OrderNotFoundException;
        }

        if ($model->status === OrderStatus::PaymentPending->value) {
            $this->payments->syncPaymentStatusFromProvider($model);
            $model = $this->orderRead->findForViewer(
                $this->gatewayUserId($request),
                $this->gatewayCanViewAllOrders($request),
                $order,
            ) ?? $model;
        }

        return response()->json(['data' => OrderResource::toArray($model)]);
    }

    public function payment(Request $request, int $order): JsonResponse
    {
        $userId = $this->gatewayUserId($request);
        $model = $this->orderRead->findForViewer(
            $userId,
            $this->gatewayCanViewAllOrders($request),
            $order,
        );

        if ($model === null) {
            throw new OrderNotFoundException;
        }

        if (! OrderPolicy::canAccessPaymentCheckout($this->gatewayRoles($request), $userId, (int) $model->user_id)) {
            abort(403, 'Payment checkout is only available to the order owner.');
        }

        return response()->json(['data' => $this->payments->paymentDetailsForOrder($model)]);
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $order = $this->createOrder->create(
            $request->userId(),
            $request->userEmail(),
            $request->idempotencyKey(),
            $request->requestFingerprint(),
            $request->lineItems(),
            $request->validated('shipping_address'),
            (string) config('order.default_currency', 'USD'),
        );

        $status = $order->getAttribute('idempotent_replay') ? 200 : 201;

        return response()->json(['data' => OrderResource::toArray($order)], $status);
    }

    public function cancel(Request $request, int $order): JsonResponse
    {
        $request->validate([
            'reason' => ['sometimes', 'string', 'max:255'],
        ]);

        $roles = $this->gatewayRoles($request);
        $isAdmin = OrderPolicy::staffCanCancelAsStaff($roles);

        if (! $isAdmin && ! OrderPolicy::customerMayCancel($roles)) {
            abort(403, 'Only customers or admins can cancel orders.');
        }

        $model = $this->cancelOrder->cancelForViewer(
            $this->gatewayUserId($request),
            $isAdmin,
            $order,
            $request->input('reason') !== null ? (string) $request->input('reason') : null,
        );

        return response()->json(['data' => OrderResource::toArray($model)]);
    }

    public function ship(Request $request, int $order): JsonResponse
    {
        if (! OrderPolicy::staffCanFulfill($this->gatewayRoles($request))) {
            abort(403, 'Only admins can ship orders.');
        }

        $model = $this->fulfillment->shipForStaff($order);

        return response()->json(['data' => OrderResource::toArray($model)]);
    }

    public function complete(Request $request, int $order): JsonResponse
    {
        if (! OrderPolicy::staffCanFulfill($this->gatewayRoles($request))) {
            abort(403, 'Only admins can complete orders.');
        }

        $model = $this->fulfillment->completeForStaff($order);

        return response()->json(['data' => OrderResource::toArray($model)]);
    }
}
