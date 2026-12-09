<?php

namespace App\Http\Controllers;

use App\Enums\EstadoPedido;
use App\Enums\Rol;
use App\Enums\TipoEntrega;
use App\Models\Pedido;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pantalla de pedidos del personal (Fase 4). Cada rol ve lo que le toca:
 *
 *   - Cocina y admin: pedidos pagados (por aceptar), en preparación y listos.
 *     El admin además ve los pendientes de pago y los que están en camino.
 *   - Repartidor: pedidos de delivery listos para tomar y sus entregas en curso.
 *
 * Los botones de cada pedido salen de PedidoPolicy (@can) y las acciones las
 * ejecuta TransicionPedidoController. En la Fase 6 esta pantalla se actualizará sola (Livewire).
 */
class GestionPedidoController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $estados = match (true) {
            $user->tieneRol(Rol::Admin) => [EstadoPedido::PendientePago, EstadoPedido::Pagado, EstadoPedido::EnPreparacion, EstadoPedido::Listo, EstadoPedido::EnCamino],
            $user->tieneRol(Rol::Cocina) => [EstadoPedido::Pagado, EstadoPedido::EnPreparacion, EstadoPedido::Listo],
            default => [EstadoPedido::Listo, EstadoPedido::EnCamino],   // repartidor
        };

        $pedidos = Pedido::query()
            ->whereIn('estado', $estados)
            ->when($user->tieneRol(Rol::Repartidor), fn ($q) => $q
                ->where('tipo_entrega', TipoEntrega::Delivery)
                // Listos para cualquiera; en camino solo los suyos.
                ->where(fn ($q) => $q->where('estado', EstadoPedido::Listo)->orWhere('repartidor_id', $user->id)))
            ->with(['cliente', 'repartidor', 'detalles'])
            ->oldest()   // los más antiguos primero: se atienden en orden de llegada
            ->get()
            ->groupBy(fn (Pedido $p) => $p->estado->value);

        return view('gestion.pedidos', [
            // Columnas en el orden del flujo, aunque estén vacías.
            'columnas' => collect($estados)->mapWithKeys(fn (EstadoPedido $e) => [$e->value => [
                'estado' => $e,
                'pedidos' => $pedidos->get($e->value, collect()),
            ]]),
        ]);
    }
}
