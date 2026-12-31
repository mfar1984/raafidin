<?php

namespace App\Http\Middleware;

use App\Support\Firm;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Applies the firm's saved settings to each request: its name, and a session long enough for the idle time it chose.
 * Also turns away a person whose account was turned off while they were signed in.
 */
class FirmContext
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            config([
                'app.name' => Firm::name(),
                // The screen signs a person out when they have been idle; the session must outlast that.
                'session.lifetime' => max((int) config('session.lifetime'), (int) Firm::get('security.timeout') + 15),
            ]);
        } catch (Throwable) {
            // The settings table is not there yet: carry on with what .env says.
        }

        return $next($request);
    }

    /**
     * Runs after the session has started, as the "active" middleware.
     */
    public static function active(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'This account has been turned off.'], 401)
                : redirect()->route('login')->with('status', 'This account has been turned off. Ask an admin of the firm.');
        }

        return $next($request);
    }
}
