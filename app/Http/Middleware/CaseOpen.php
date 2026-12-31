<?php

namespace App\Http\Middleware;

use App\Models\LegalCase;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A case the person may not open does not exist as far as they can tell.
 */
class CaseOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        $case = $request->route('case');
        abort_unless($case instanceof LegalCase && $case->openTo($request->user()), 404);

        return $next($request);
    }
}
