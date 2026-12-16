<?php

use App\Http\Middleware\EnsureActive;
use App\Http\Middleware\EnsureCertified;
use App\Http\Middleware\EnsureRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Behind a hosting proxy: needed for the visitor's address (rate limits) and https links.
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies);
        }
        $middleware->alias([
            'role' => EnsureRole::class,
            'active' => EnsureActive::class,
            'certified' => EnsureCertified::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // The API is consumed by the React app: always answer with JSON
        // (no redirects to a web login page).
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );
    })->create();
