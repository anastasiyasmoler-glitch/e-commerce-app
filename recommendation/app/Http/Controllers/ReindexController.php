<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ReindexRequest;
use App\Jobs\ReindexFromProjectionsJob;
use Illuminate\Http\JsonResponse;

class ReindexController extends Controller
{
    public function store(ReindexRequest $request): JsonResponse
    {
        ReindexFromProjectionsJob::dispatch($request->storeId());

        return response()->json([
            'data' => [
                'status' => 'queued',
                'store_id' => $request->storeId(),
            ],
        ], 202);
    }
}
