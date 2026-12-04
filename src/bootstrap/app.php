<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Todas las rutas web pasan por ResolveTenant (detecta el restaurante por subdominio).
        $middleware->appendToGroup('web', \App\Http\Middleware\ResolveTenant::class);

        // IMPORTANTE: el restaurante debe conocerse ANTES de SubstituteBindings
        // (el middleware que convierte /pedidos/{pedido} en un modelo). Si no, la
        // búsqueda del modelo se haría sin el filtro por tenant_id y un usuario
        // podría abrir datos de otro restaurante cambiando el ID en la URL.
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: \App\Http\Middleware\ResolveTenant::class,
        );

        // Alias para usar ->middleware('rol:admin,cocina') en las rutas.
        $middleware->alias([
            'rol' => \App\Http\Middleware\EnsureRol::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
