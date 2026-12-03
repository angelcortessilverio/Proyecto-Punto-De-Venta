<?php

use App\Http\Middleware\NivelMinimo;
use App\Http\Middleware\VencerPedidos;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Detrás del proxy de Railway: confiar en X-Forwarded-* para que los enlaces salgan con https.
        $middleware->trustProxies(at: '*');
        $middleware->alias(['nivel' => NivelMinimo::class]);
        $middleware->web(append: [VencerPedidos::class]);

        // Panel → login de empleados; tienda → login de clientes.
        $middleware->redirectGuestsTo(fn (Request $r) => $r->is('panel', 'panel/*') ? route('panel.login') : route('tienda.login'));
        $middleware->redirectUsersTo(fn (Request $r) => $r->is('panel', 'panel/*') ? route('panel.inicio') : route('tienda.inicio'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
