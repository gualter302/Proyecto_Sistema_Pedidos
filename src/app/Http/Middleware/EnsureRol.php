<?php

namespace App\Http\Middleware;

use App\Enums\Rol;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe una ruta a ciertos roles.
 *
 * Uso en rutas:  ->middleware('rol:admin')  o  ->middleware('rol:admin,cocina')
 * Lo que va después de ":" llega como parámetros extra ($roles).
 */
class EnsureRol
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $permitidos = array_map(fn (string $rol) => Rol::from($rol), $roles);

        abort_unless($request->user()?->tieneRol(...$permitidos), 403, 'No tienes permiso para esta sección.');

        return $next($request);
    }
}
