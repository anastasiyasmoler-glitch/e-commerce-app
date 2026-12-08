<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Ecommerce\GatewayTrust\GatewayIdentityHmac;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Identity is established by the Auth gateway (JWT validated there via auth_request).
 * Order requires a signed X-Gateway-Trust token alongside X-Auth-User-* headers.
 */
class TrustGatewayUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $userId = $request->header('X-Auth-User-Id');
        $email = $request->header('X-Auth-User-Email');

        if (! is_numeric($userId) || ! is_string($email) || trim($email) === '') {
            abort(401, 'Authentication required.');
        }

        $roles = $request->header('X-Auth-User-Roles');
        $roleCsv = is_string($roles) ? trim($roles) : '';
        $secret = (string) config('gateway.trust_secret');

        if ($secret === '') {
            abort(503, 'Gateway trust is not configured.');
        }

        $trust = (string) $request->header('X-Gateway-Trust', '');

        if (! GatewayIdentityHmac::verify($secret, $trust, (int) $userId, trim($email), $roleCsv)) {
            abort(401, 'Invalid gateway identity.');
        }

        $request->attributes->set('auth_user_id', (int) $userId);
        $request->attributes->set('auth_user_email', trim($email));
        $request->attributes->set('auth_user_roles', $roleCsv);

        return $next($request);
    }
}
