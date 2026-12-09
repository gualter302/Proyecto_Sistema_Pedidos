<?php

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
    ->withMiddleware(function (Middleware $middleware): void {
        // Todas las rutas web pasan por ResolveTenant (detecta el restaurante por subdominio).
        $middleware->appendToGroup('web', \App\Http\Middleware\ResolveTenant::class);

        // Fase 7: la API (routes/api.php, prefijo /api) también se resuelve por subdominio
        // y exige estar dentro de un restaurante.
        $middleware->appendToGroup('api', [
            \App\Http\Middleware\ResolveTenant::class,
            \App\Http\Middleware\RequireTenant::class,
        ]);

        // IMPORTANTE: el restaurante debe conocerse ANTES de SubstituteBindings
        // (el middleware que convierte /pedidos/{pedido} en un modelo). Si no, la
        // búsqueda del modelo se haría sin el filtro por tenant_id y un usuario
        // podría abrir datos de otro restaurante cambiando el ID en la URL.
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: \App\Http\Middleware\ResolveTenant::class,
        );
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: \App\Http\Middleware\RequireTenant::class,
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

        // Fase 7: una regla de negocio incumplida (stock, horario, plazo de pago...) en la API
        // se responde como 422 con el mensaje, igual que un error de validación.
        $exceptions->render(function (\App\Exceptions\PedidoException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
        });
    })->create();
