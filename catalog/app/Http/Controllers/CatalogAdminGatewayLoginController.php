<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

class CatalogAdminGatewayLoginController extends Controller
{
    public function store(): JsonResponse
    {
        return response()->json(['ok' => true]);
    }
}
