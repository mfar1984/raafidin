<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through only for the people the firm trusts with it:
 * "active" for anyone whose account is on, "manage" for those who may change settings, "admin" for admins.
 */
class Role
{
    public function handle(Request $request, Closure $next, string $need = 'active'): Response
    {
        if ($need === 'active') {
            return FirmContext::active($request, $next);
        }

        $user = $request->user();
        $allowed = $user && ($need === 'admin' ? $user->isAdmin() : $user->canManage());
        abort_unless($allowed, 403, $need === 'admin' ? 'Only an admin of the firm can do this.' : 'Only the people who look after the firm’s settings can do this.');

        return $next($request);
    }
}
