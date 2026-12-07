<?php

namespace App\Http\Controllers;

use App\Enums\TipoEntrega;
use App\Exceptions\PedidoException;
use App\Http\Requests\ConfirmarPedidoRequest;
use App\Models\Pedido;
use App\Services\CarritoService;
use App\Services\PedidoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Pedidos del cliente: confirmar el carrito (RF-16, RF-17) y consultar sus pedidos (RF-21).
 *
 * Controlador delgado: valida el formato (Form Request), llama a PedidoService
 * y traduce el resultado a una respuesta (redirección + mensaje).
 */
class PedidoController extends Controller
{
    public function index(Request $request): View
    {
        return view('pedidos.index', [
            'pedidos' => $request->user()->pedidos()->withCount('detalles')->latest()->paginate(10),
        ]);
    }

    public function show(Pedido $pedido): View
    {
        Gate::authorize('view', $pedido); // PedidoPolicy::view -> 403 si no es suyo

        return view('pedidos.show', ['pedido' => $pedido->load(['detalles', 'historial.usuario'])]);
    }

    public function store(ConfirmarPedidoRequest $request, CarritoService $carrito, PedidoService $pedidos): RedirectResponse
    {
        $lineas = $carrito->paraPedido();

        if ($lineas === []) {
            return redirect()->route('carrito.index')->with('error', 'Tu carrito está vacío.');
        }

        try {
            $pedido = $pedidos->crear(
                $request->user(),
                $lineas,
                TipoEntrega::from($request->validated('tipo_entrega')),
                $request->validated('direccion'),
                $request->validated('notas'),
            );
        } catch (PedidoException $e) {
            // Regla de negocio incumplida: volvemos al carrito con el motivo y lo escrito.
            return redirect()->route('carrito.index')->withInput()->with('error', $e->getMessage());
        }

        $carrito->vaciar();

        return redirect()->route('pedidos.show', $pedido)
            ->with('status', "¡Pedido {$pedido->numero()} creado! Tienes ".PedidoService::MINUTOS_PARA_PAGAR.' minutos para pagarlo.');
    }
}
