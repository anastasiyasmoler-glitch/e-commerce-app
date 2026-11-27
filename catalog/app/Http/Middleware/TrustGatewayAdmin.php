<?php

namespace App\Http\Middleware;

use App\Models\User;
use Ecommerce\GatewayTrust\GatewayIdentityHmac;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class TrustGatewayAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $userId = $request->header('X-Auth-User-Id');
        $email = $request->header('X-Auth-User-Email');
        $rolesHeader = $request->header('X-Auth-User-Roles');
        $roles = is_string($rolesHeader)
            ? array_values(array_filter(array_map('trim', explode(',', $rolesHeader))))
            : [];

        if (! is_numeric($userId) || ! is_string($email) || $email === '' || ! in_array('admin', $roles, true)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(403, 'Access denied.');
        }

        $secret = (string) config('gateway.trust_secret');
        $roleCsv = implode(',', $roles);

        if ($secret === '' || ! GatewayIdentityHmac::verify(
            $secret,
            (string) $request->header('X-Gateway-Trust', ''),
            (int) $userId,
            $email,
            $roleCsv,
        )) {
            Auth::logout();
            $request->session()->forget('filament_gateway_admin');
            abort(401, 'Invalid gateway identity.');
        }

        $name = (string) ($request->header('X-Auth-User-Name') ?: 'Admin');

        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => Str::random(32),
            ],
        );

        Auth::login($user);
        $request->session()->put('filament_gateway_admin', true);
        $request->session()->put('filament_gateway_user_id', (int) $userId);

        if ($request->query->has('token')) {
            $cleanQuery = $request->query->all();
            unset($cleanQuery['token']);
            $target = $request->url().($cleanQuery !== [] ? '?'.http_build_query($cleanQuery) : '');

            return redirect()->to($target);
        }

        return $next($request);
    }
}