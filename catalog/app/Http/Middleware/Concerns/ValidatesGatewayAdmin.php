<?php

declare(strict_types=1);

namespace App\Http\Middleware\Concerns;

use Ecommerce\GatewayTrust\GatewayIdentityHmac;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

trait ValidatesGatewayAdmin
{
    /**
     * @return list<string>
     */
    private function gatewayRoles(Request $request): array
    {
        $rolesHeader = $request->header('X-Auth-User-Roles');

        return is_string($rolesHeader)
            ? array_values(array_filter(array_map('trim', explode(',', $rolesHeader))))
            : [];
    }

    private function requestHasValidGatewayAdmin(Request $request): bool
    {
        $userId = $request->header('X-Auth-User-Id');
        $email = trim((string) $request->header('X-Auth-User-Email', ''));
        $roles = $this->gatewayRoles($request);

        if (! is_numeric($userId) || $email === '' || ! in_array('admin', $roles, true)) {
            return false;
        }

        $secret = (string) config('gateway.trust_secret');
        $roleCsv = implode(',', $roles);

        if ($secret === '') {
            return false;
        }

        return GatewayIdentityHmac::verify(
            $secret,
            (string) $request->header('X-Gateway-Trust', ''),
            (int) $userId,
            $email,
            $roleCsv,
        );
    }

    private function flushFilamentGatewaySession(Request $request): void
    {
        Auth::logout();
        $request->session()->forget('filament_gateway_admin');
        $request->session()->forget('filament_gateway_user_id');
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
