<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Tenancy\TenantManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        // En el dominio central no se trabaja: si el usuario pertenece a un restaurante,
        // cerramos esta sesión y lo mandamos a iniciar sesión en el subdominio de su restaurante.
        $tenant = $request->user()->tenant;
        if (! app(TenantManager::class)->hasTenant() && $tenant) {
            Auth::guard('web')->logout();

            return redirect()->to($tenant->url($request, '/login'))
                ->with('status', "Inicia sesión en {$tenant->nombre}.");
        }

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
