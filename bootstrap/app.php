<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->append(\App\Http\Middleware\SecurityHeadersMiddleware::class);
        $middleware->prepend(\App\Http\Middleware\KeycloakPostLogoutRedirect::class);
        // Middleware 'auth' (rute file surat masuk yang dipakai admin & portal): tamu ke login panelnya.
        $middleware->redirectGuestsTo(fn (\Illuminate\Http\Request $request) => $request->is('portal*') || str_contains((string) $request->headers->get('referer'), '/portal')
            ? url('/portal/login')
            : url('/admin/login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
