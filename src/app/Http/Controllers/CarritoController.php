<?php

namespace App\Http\Controllers;

use App\Enums\TipoEntrega;
use App\Models\Producto;
use App\Services\CarritoService;
use App\Tenancy\TenantManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Carrito del cliente (RF-16). Solo maneja la sesión: el pedido real se crea en PedidoController.
 *
 * {producto} usa route model binding con el global scope: un producto de otro restaurante da 404.
 */
class CarritoController extends Controller
{
    public function __construct(private CarritoService $carrito) {}

    /** Carrito + formulario para confirmar el pedido. */
    public function index(TenantManager $tenancy): View
    {
        $lineas = $this->carrito->lineas();

        return view('carrito.index', [
            'tenant' => $tenancy->tenant(),
            'lineas' => $lineas,
            'subtotal' => round($lineas->sum('subtotal'), 2),
            'tiposEntrega' => TipoEntrega::cases(),
        ]);
    }

    public function agregar(Request $request, Producto $producto): RedirectResponse
    {
        $datos = $request->validate(['cantidad' => ['required', 'integer', 'min:1', 'max:'.CarritoService::MAX_POR_PRODUCTO]]);

        // Solo lo que se ve en el menú se puede agregar.
        abort_unless($producto->disponible && $producto->categoria?->activo, 404);

        $this->carrito->agregar($producto, (int) $datos['cantidad']);

        return back()->with('status', "Agregado al carrito: {$datos['cantidad']} × {$producto->nombre}.");
    }

    public function actualizar(Request $request, Producto $producto): RedirectResponse
    {
        $datos = $request->validate([
            'cantidad' => ['required', 'integer', 'min:1', 'max:'.CarritoService::MAX_POR_PRODUCTO],
            'notas' => ['nullable', 'string', 'max:255'],
        ]);

        $this->carrito->actualizar($producto, (int) $datos['cantidad'], $datos['notas'] ?? null);

        return redirect()->route('carrito.index')->with('status', 'Carrito actualizado.');
    }

    public function quitar(Producto $producto): RedirectResponse
    {
        $this->carrito->quitar($producto);

        return redirect()->route('carrito.index')->with('status', "Se quitó {$producto->nombre} del carrito.");
    }
}
