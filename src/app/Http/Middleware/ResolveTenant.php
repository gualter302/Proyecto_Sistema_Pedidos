<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lee el subdominio del request y fija el restaurante actual en el TenantManager.
 *
 * - localhost             -> dominio central (landing y registro de restaurantes)
 * - pizzeria.localhost    -> restaurante con slug "pizzeria"
 * - noexiste.localhost    -> 404
 * - restaurante inactivo  -> 404
 */
class ResolveTenant
{
    public function __construct(private TenantManager $tenancy) {}

    public function handle(Request $request, Closure $next): Response
    {
        $slug = $this->slugDesdeHost($request->getHost());

        if ($slug === null) {
            $this->tenancy->setTenant(null); // dominio central: sin restaurante

            return $next($request);
        }

        $tenant = Tenant::where('slug', $slug)->where('activo', true)->firstOrFail();
        $this->tenancy->setTenant($tenant);

        $user = $request->user();

        // Fase 7: en la API no hay sesión ni redirecciones. Un token emitido en la pizzería
        // NO sirve en la cevichería (403), y el token de un usuario desactivado deja de servir.
        if (! $request->hasSession()) {
            abort_if($user && (int) $user->tenant_id !== (int) $tenant->id, 403, 'Este token pertenece a otro restaurante.');
            abort_if($user && $user->activo === false, 403, 'Tu cuenta fue desactivada por el administrador.');

            return $next($request);
        }

        // Defensa extra: si hay sesión de un usuario de OTRO restaurante, lo enviamos al suyo.
        if ($user && $user->tenant_id !== $tenant->id && $user->tenant) {
            return redirect()->to($user->tenant->url($request, $request->getRequestUri()));
        }

        // Paso 2.5: si el admin desactivó a este usuario mientras tenía la sesión abierta,
        // la cerramos en su siguiente request (el login ya rechaza a los inactivos).
        if ($user && $user->activo === false) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'Tu cuenta fue desactivada por el administrador.');
        }

        return $next($request);
    }

    /** "pizzeria.localhost" -> "pizzeria"; "localhost" -> null. */
    private function slugDesdeHost(string $host): ?string
    {
        $central = config('app.central_domain');

        if ($host === $central || ! str_ends_with($host, '.'.$central)) {
            return null;
        }

        return substr($host, 0, -strlen('.'.$central));
    }
}
