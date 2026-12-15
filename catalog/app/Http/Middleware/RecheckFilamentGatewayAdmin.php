<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Middleware\Concerns\ValidatesGatewayAdmin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** SECU-18: invalidate Filament session when gateway headers no longer grant admin. */
class RecheckFilamentGatewayAdmin
{
    use ValidatesGatewayAdmin;

    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        if ($this->requestHasValidGatewayAdmin($request)) {
            return $next($request);
        }

        if ($this->requestHasGatewayIdentityHeaders($request)) {
            $this->flushFilamentGatewaySession($request);

            abort(403, 'Access denied.');
        }

        if ($request->session()->get('filament_gateway_admin') === true) {
            return $next($request);
        }

        $this->flushFilamentGatewaySession($request);

        abort(403, 'Access denied.');
    }

    private function requestHasGatewayIdentityHeaders(Request $request): bool
    {
        $userId = trim((string) $request->header('X-Auth-User-Id', ''));
        $trust = trim((string) $request->header('X-Gateway-Trust', ''));

        // Gateway nginx clears identity on GET /catalog-admin by sending empty headers.
        return $userId !== '' || $trust !== '';
    }
}
