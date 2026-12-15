<?php

declare(strict_types=1);

namespace Ecommerce\Observability\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RestrictMetricsToInternalClients
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->isTrustedClient($request->ip())) {
            abort(403, 'Forbidden');
        }

        return $next($request);
    }

    private function isTrustedClient(?string $ip): bool
    {
        if ($ip === null || $ip === '') {
            return false;
        }

        if ($ip === '127.0.0.1' || $ip === '::1') {
            return true;
        }

        if (str_starts_with($ip, '10.')) {
            return true;
        }

        if (str_starts_with($ip, '192.168.')) {
            return true;
        }

        if (! str_starts_with($ip, '172.')) {
            return false;
        }

        $secondOctet = (int) explode('.', $ip)[1];

        return $secondOctet >= 16 && $secondOctet <= 31;
    }
}