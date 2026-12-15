<?php

declare(strict_types=1);

namespace Ecommerce\Observability\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Throwable;

class OperationalHealthController
{
    public function healthz(): Response
    {
        return response('ok', 200)->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function readyz(): JsonResponse|Response
    {
        try {
            DB::connection()->getPdo();
        } catch (Throwable) {
            return response()->json(['message' => 'database not ready'], 503);
        }

        return response('ok', 200)->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}