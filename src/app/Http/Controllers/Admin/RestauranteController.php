<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RestauranteRequest;
use App\Tenancy\TenantManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Configuración del restaurante actual (RF-08): horario, costo de envío, pedido mínimo, contacto.
 *
 * No recibe un {id} en la URL: el restaurante que se edita SIEMPRE es el del
 * subdominio (TenantManager). Así es imposible editar los datos de otro restaurante.
 */
class RestauranteController extends Controller
{
    public function __construct(private TenantManager $tenancy) {}

    public function edit(): View
    {
        return view('admin.restaurante.edit', ['tenant' => $this->tenancy->tenant()]);
    }

    public function update(RestauranteRequest $request): RedirectResponse
    {
        $this->tenancy->tenant()->update($request->validated());

        return redirect()->route('admin.restaurante.edit')->with('status', 'Datos del restaurante actualizados.');
    }
}
