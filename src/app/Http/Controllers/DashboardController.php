<?php

namespace App\Http\Controllers;

use App\Enums\Rol;
use App\Models\Ingrediente;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Controlador de una sola acción (__invoke): se usa como Route::get('/dashboard', DashboardController::class).
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, TenantManager $tenancy): View|RedirectResponse
    {
        $user = $request->user();

        // Dominio central: aquí no hay panel, cada usuario trabaja en su restaurante.
        if (! $tenancy->hasTenant()) {
            return $user->tenant
                ? redirect()->to($user->tenant->url($request, '/dashboard'))
                : redirect('/');
        }

        // Conteo de usuarios por rol (solo lo ve el admin).
        // Gracias al global scope, User::... ya está filtrado por el restaurante actual.
        $usuariosPorRol = $user->tieneRol(Rol::Admin)
            ? User::selectRaw('rol, count(*) as total')->groupBy('rol')->pluck('total', 'rol')
            : collect();

        return view('dashboard', [
            'tenant' => $tenancy->tenant(),
            'usuariosPorRol' => $usuariosPorRol,
            // Alerta de reabastecimiento (RF-14), solo para el admin.
            'bajoStock' => $user->tieneRol(Rol::Admin) ? Ingrediente::bajoStock()->orderBy('nombre')->pluck('nombre') : collect(),
        ]);
    }
}
