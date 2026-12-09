<?php

namespace App\Http\Middleware;

use App\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * La API solo existe dentro de un restaurante (Fase 7): pizzeria.localhost/api/...
 * En el dominio central (localhost/api/...) no hay menú ni pedidos que mostrar -> 404.
 *
 * ResolveTenant ya corrió antes (también está en el grupo "api") y fijó el restaurante.
 */
class RequireTenant
{
    public function __construct(private TenantManager $tenancy) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->tenancy->hasTenant(), 404, 'La API se usa desde el subdominio del restaurante.');

        return $next($request);
    }
}
