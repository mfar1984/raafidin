<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The firm's saved name and idle time apply before the session starts.
        $middleware->web(prepend: [\App\Http\Middleware\FirmContext::class]);
        $middleware->alias([
            'role' => \App\Http\Middleware\Role::class,
            'case.open' => \App\Http\Middleware\CaseOpen::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A form sent after the session ended (status 419) goes back to the sign-in page with a plain reason.
        $exceptions->respond(function (Response $response) {
            if ($response->getStatusCode() === 419) {
                return redirect()->route('login')->with('status', 'Your session has ended. Sign in again.');
            }

            return $response;
        });
    })->create();
