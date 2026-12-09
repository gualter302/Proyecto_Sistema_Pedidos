<?php

namespace App\Http\Controllers;

use App\Enums\Rol;
use App\Exceptions\PedidoException;
use App\Models\Pedido;
use App\Services\FlujoPedidoService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Botones del flujo del pedido (Fase 4). Cada acción hace lo mismo:
 *   1. PedidoPolicy decide si este usuario puede (403 si su rol no corresponde).
 *   2. FlujoPedidoService ejecuta la transición (stock + historial).
 *   3. Si una regla lo impide (PedidoException), vuelve con el mensaje de error.
 */
class TransicionPedidoController extends Controller
{
    public function __construct(private FlujoPedidoService $flujo) {}

    public function aceptar(Request $request, Pedido $pedido): RedirectResponse
    {
        return $this->ejecutar('aceptar', $pedido, fn () => $this->flujo->aceptar($pedido, $request->user()), 'aceptado: en preparación');
    }

    public function rechazar(Request $request, Pedido $pedido): RedirectResponse
    {
        $motivo = $request->validate(['motivo' => ['required', 'string', 'max:255']])['motivo'];

        return $this->ejecutar('rechazar', $pedido, fn () => $this->flujo->rechazar($pedido, $request->user(), $motivo), 'rechazado');
    }

    public function listo(Request $request, Pedido $pedido): RedirectResponse
    {
        return $this->ejecutar('marcarListo', $pedido, fn () => $this->flujo->marcarListo($pedido, $request->user()), 'listo');
    }

    public function tomar(Request $request, Pedido $pedido): RedirectResponse
    {
        return $this->ejecutar('tomar', $pedido, fn () => $this->flujo->tomar($pedido, $request->user()), 'en camino');
    }

    public function entregar(Request $request, Pedido $pedido): RedirectResponse
    {
        return $this->ejecutar('entregar', $pedido, fn () => $this->flujo->entregar($pedido, $request->user()), 'entregado');
    }

    /** Roles que alguna vez pueden hacer cada acción (el estado lo revisa la Policy). */
    private const ROLES = [
        'aceptar' => [Rol::Cocina, Rol::Admin],
        'rechazar' => [Rol::Cocina, Rol::Admin],
        'marcarListo' => [Rol::Cocina, Rol::Admin],
        'tomar' => [Rol::Repartidor],
        'entregar' => [Rol::Cocina, Rol::Admin, Rol::Repartidor],
    ];

    private function ejecutar(string $habilidad, Pedido $pedido, Closure $accion, string $resultado): RedirectResponse
    {
        if (Gate::denies($habilidad, $pedido)) {
            // Rol equivocado (ej: un repartidor intenta "aceptar") -> 403.
            abort_unless(request()->user()->tieneRol(...self::ROLES[$habilidad]), 403);

            // Rol correcto pero el pedido ya cambió (otro compañero lo atendió primero,
            // o la pantalla estaba desactualizada) -> mensaje claro en vez de un 403.
            return back()->with('error', "El pedido {$pedido->numero()} está «{$pedido->estado->etiqueta()}»: esa acción ya no aplica.");
        }

        try {
            $accion();
        } catch (PedidoException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "Pedido {$pedido->numero()} {$resultado}.");
    }
}
