<?php

namespace App\Http\Controllers\Api;

use App\Enums\MetodoPago;
use App\Enums\Rol;
use App\Http\Controllers\Controller;
use App\Http\Resources\PedidoResource;
use App\Models\Pedido;
use App\Services\FlujoPedidoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * POST /api/pedidos/{pedido}/{accion} — transiciones de estado por la API (RF-41).
 *
 * Un solo endpoint para todas las acciones; cada una se mapea a su habilidad de
 * PedidoPolicy y a su método de FlujoPedidoService (la misma lógica que la web):
 *
 *   cliente:    pagar {metodo}, cancelar {motivo?}
 *   cocina:     aceptar, rechazar {motivo}, listo, entregar (retiro en el local)
 *   repartidor: tomar, entregar
 */
class FlujoPedidoController extends Controller
{
    /** acción de la URL => [habilidad de la Policy, roles que alguna vez pueden hacerla] */
    public const ACCIONES = [
        'pagar' => ['pagar', [Rol::Cliente]],
        'cancelar' => ['cancelar', [Rol::Cliente]],
        'aceptar' => ['aceptar', [Rol::Cocina, Rol::Admin]],
        'rechazar' => ['rechazar', [Rol::Cocina, Rol::Admin]],
        'listo' => ['marcarListo', [Rol::Cocina, Rol::Admin]],
        'tomar' => ['tomar', [Rol::Repartidor]],
        'entregar' => ['entregar', [Rol::Cocina, Rol::Admin, Rol::Repartidor]],
    ];

    public function __invoke(Request $request, Pedido $pedido, string $accion, FlujoPedidoService $flujo): JsonResponse
    {
        [$habilidad, $roles] = self::ACCIONES[$accion];
        $user = $request->user();

        if (Gate::denies($habilidad, $pedido)) {
            // Rol equivocado o pedido ajeno -> 403. Rol correcto pero el pedido ya está
            // en otro estado (alguien se adelantó) -> 409 Conflict con un mensaje claro.
            $esCliente = $user->tieneRol(Rol::Cliente);
            abort_unless($user->tieneRol(...$roles) && (! $esCliente || (int) $pedido->cliente_id === (int) $user->id), 403);

            return response()->json([
                'message' => "El pedido {$pedido->numero()} está «{$pedido->estado->etiqueta()}»: esa acción ya no aplica.",
            ], 409);
        }

        match ($accion) {
            'pagar' => $flujo->pagar($pedido, $user, MetodoPago::from(
                $request->validate(['metodo' => ['required', Rule::enum(MetodoPago::class)]])['metodo'])),
            'cancelar' => $flujo->cancelar($pedido, $user,
                $request->validate(['motivo' => ['nullable', 'string', 'max:255']])['motivo'] ?? null),
            'aceptar' => $flujo->aceptar($pedido, $user),
            'rechazar' => $flujo->rechazar($pedido, $user,
                $request->validate(['motivo' => ['required', 'string', 'max:255']])['motivo']),
            'listo' => $flujo->marcarListo($pedido, $user),
            'tomar' => $flujo->tomar($pedido, $user),
            'entregar' => $flujo->entregar($pedido, $user),
        };

        return (new PedidoResource($pedido->fresh()->load(['historial', 'pagos'])))->response();
    }

    /**
     * PUT /api/pedidos/{pedido}/estado {"accion": "aceptar", ...} — Fase 9.
     *
     * Misma operación que la ruta anterior, pero con la acción en el cuerpo, que es la
     * forma REST que pide la guía de la Unidad 4. Ambas rutas comparten la lógica.
     */
    public function estado(Request $request, Pedido $pedido, FlujoPedidoService $flujo): JsonResponse
    {
        $accion = $request->validate([
            'accion' => ['required', 'string', Rule::in(array_keys(self::ACCIONES))],
        ])['accion'];

        return $this($request, $pedido, $accion, $flujo);
    }
}
