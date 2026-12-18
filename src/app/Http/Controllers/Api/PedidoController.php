<?php

namespace App\Http\Controllers\Api;

use App\Enums\EstadoPedido;
use App\Enums\Rol;
use App\Enums\TipoEntrega;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CrearPedidoRequest;
use App\Http\Resources\PedidoResource;
use App\Jobs\GenerarComprobantePedido;
use App\Models\Pedido;
use App\Services\PedidoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Validation\Rule;

/**
 * Pedidos por la API (Fase 7, RF-41). Mismo PedidoService y misma PedidoPolicy que la web:
 * solo cambia la forma de responder (JSON en vez de vistas y redirecciones).
 */
class PedidoController extends Controller
{
    /**
     * GET /api/pedidos[?estado=pagado]
     *   - Cliente: sus pedidos.
     *   - Repartidor: deliveries listos para tomar + los que él lleva.
     *   - Cocina / admin: todos los del restaurante.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filtro = $request->validate(['estado' => ['nullable', Rule::enum(EstadoPedido::class)]])['estado'] ?? null;
        $user = $request->user();

        $pedidos = Pedido::query()
            ->when($user->tieneRol(Rol::Cliente), fn ($q) => $q->where('cliente_id', $user->id))
            ->when($user->tieneRol(Rol::Repartidor), fn ($q) => $q
                ->where('tipo_entrega', TipoEntrega::Delivery)
                ->where(fn ($q) => $q->where('estado', EstadoPedido::Listo)->orWhere('repartidor_id', $user->id)))
            ->when($filtro, fn ($q) => $q->where('estado', $filtro))
            ->with(['cliente', 'repartidor'])
            ->latest()->orderByDesc('id')
            ->paginate(15);

        return PedidoResource::collection($pedidos);   // incluye links y meta de la paginación
    }

    /** GET /api/pedidos/{pedido} — detalle completo. Otro restaurante = 404; pedido ajeno = 403. */
    public function show(Pedido $pedido): PedidoResource
    {
        Gate::authorize('view', $pedido);

        return new PedidoResource($pedido->load(['cliente', 'repartidor', 'detalles', 'historial', 'pagos']));
    }

    /**
     * GET /api/pedidos/{id}/comprobante — Fase 9: el PDF que generó el worker.
     * 404 con mensaje mientras el job todavía no lo genera (o si el pedido no se pagó).
     */
    public function comprobante(Pedido $pedido): Response
    {
        Gate::authorize('view', $pedido);

        $ruta = GenerarComprobantePedido::ruta($pedido);
        if (! Storage::disk('local')->exists($ruta)) {
            return response()->json(['message' => 'El comprobante todavía no está disponible.'], 404);
        }

        return Storage::disk('local')->download($ruta, "comprobante-{$pedido->numero()}.pdf");
    }

    /** POST /api/pedidos — crea el pedido (queda pendiente de pago por 15 minutos). */
    public function store(CrearPedidoRequest $request, PedidoService $pedidos): JsonResponse
    {
        // Si una regla del negocio falla, PedidoService lanza PedidoException y
        // bootstrap/app.php la convierte en un 422 con el mensaje.
        $pedido = $pedidos->crear(
            $request->user(),
            $request->validated('items'),
            TipoEntrega::from($request->validated('tipo_entrega')),
            $request->validated('direccion'),
            $request->validated('notas'),
        );

        return (new PedidoResource($pedido->load(['detalles', 'historial'])))
            ->response()
            ->setStatusCode(201);
    }
}
