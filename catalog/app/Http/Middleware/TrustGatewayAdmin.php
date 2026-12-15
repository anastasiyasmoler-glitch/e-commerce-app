<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Middleware\Concerns\ValidatesGatewayAdmin;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class TrustGatewayAdmin
{
    use ValidatesGatewayAdmin;

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->hasEstablishedFilamentGatewaySession($request)) {
            return $next($request);
        }

        if (! $this->requestHasValidGatewayAdmin($request)) {
            $userId = $request->header('X-Auth-User-Id');
            $email = trim((string) $request->header('X-Auth-User-Email', ''));
            $roles = $this->gatewayRoles($request);

            if (is_numeric($userId) && $email !== '' && $roles !== [] && ! in_array('admin', $roles, true)) {
                $this->flushFilamentGatewaySession($request);
                abort(403, 'Access denied.');
            }

            if (is_numeric($userId) && $email !== '' && in_array('admin', $roles, true)) {
                abort(401, 'Invalid gateway identity.');
            }

            $this->flushFilamentGatewaySession($request);
            abort(403, 'Access denied.');
        }

        $userId = $request->header('X-Auth-User-Id');
        $email = trim((string) $request->header('X-Auth-User-Email', ''));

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
        // Catalog User id (not Auth-service id) — gateway user ids do not match Filament users.
        $request->session()->put('filament_gateway_user_id', $user->id);

        if ($request->query->has('token')) {
            $cleanQuery = $request->query->all();
            unset($cleanQuery['token']);
            $target = $request->url().($cleanQuery !== [] ? '?'.http_build_query($cleanQuery) : '');

            return redirect()->to($target);
        }

        return $next($request);
    }

    private function hasEstablishedFilamentGatewaySession(Request $request): bool
    {
        $gatewayUserId = $request->session()->get('filament_gateway_user_id');

        return Auth::check()
            && $request->session()->get('filament_gateway_admin') === true
            && is_numeric($gatewayUserId)
            && (int) Auth::id() === (int) $gatewayUserId;
    }
}
