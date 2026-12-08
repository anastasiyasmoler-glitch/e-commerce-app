<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Concerns\ResolvesGatewayUser;
use App\Http\Requests\ListNotificationsRequest;
use App\Models\NotificationLog;
use App\Services\NotificationDispatchService;
use App\Services\NotificationHistoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class NotificationHistoryController extends Controller
{
    use ResolvesGatewayUser;

    public function __construct(
        private readonly NotificationHistoryService $history,
    ) {}

    public function index(ListNotificationsRequest $request): JsonResponse
    {
        $page = $this->history->list($request->filters());

        return response()->json([
            'data' => collect($page->items())
                ->map(fn (NotificationLog $log) => $this->present($log))
                ->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        if (! $this->gatewayIsStaff($request)) {
            abort(403, 'Only staff can view notification history.');
        }

        $log = $this->history->find($id);

        if ($log === null) {
            abort(404);
        }

        return response()->json(['data' => $this->present($log)]);
    }

    public function replay(Request $request, string $id, NotificationDispatchService $dispatch): JsonResponse
    {
        if (! $this->gatewayIsAdmin($request)) {
            abort(403, 'Only admins can replay notifications.');
        }

        try {
            $log = $dispatch->replayNotificationLog($id);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (RuntimeException $exception) {
            if (str_contains($exception->getMessage(), 'not found')) {
                abort(404);
            }

            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Notification replay queued.',
            'data' => $this->present($log),
        ], 202);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(NotificationLog $log): array
    {
        return [
            'id' => (string) $log->getKey(),
            'event' => $log->event,
            'channel' => $log->channel,
            'recipient' => $log->recipient,
            'payload' => $log->payload,
            'status' => $log->status,
            'attempts' => $log->attempts,
            'error_message' => $log->error_message,
            'is_dlq' => $log->is_dlq,
            'sent_at' => $log->sent_at,
            'created_at' => $log->created_at,
        ];
    }
}
