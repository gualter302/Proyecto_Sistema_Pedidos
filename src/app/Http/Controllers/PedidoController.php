<?php

namespace App\Http\Controllers;

use App\Enums\EstadoPedido;
use App\Enums\MetodoPago;
use App\Enums\TipoEntrega;
use App\Exceptions\PedidoException;
use App\Http\Requests\ConfirmarPedidoRequest;
use App\Jobs\GenerarComprobantePedido;
use App\Models\Pedido;
use App\Services\CarritoService;
use App\Services\FlujoPedidoService;
use App\Services\PedidoService;
use Illuminate\Validation\Rule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

        return view('pedidos.show', [
            'pedido' => $pedido->load(['detalles', 'historial.usuario', 'pagos']),
            'metodosPago' => MetodoPago::cases(),
        ]);
    }

    /** Fase 9: descarga el comprobante PDF que generó el worker en segundo plano. */
    public function comprobante(Pedido $pedido): StreamedResponse|RedirectResponse
    {
        Gate::authorize('view', $pedido);

        $ruta = GenerarComprobantePedido::ruta($pedido);
        if (! Storage::disk('local')->exists($ruta)) {
            return back()->with('error', 'El comprobante se está generando. Intenta de nuevo en unos segundos.');
        }

        return Storage::disk('local')->download($ruta, "comprobante-{$pedido->numero()}.pdf");
    }

    /** Pago simulado del pedido pendiente (RF-30). */
    public function pagar(Request $request, Pedido $pedido, FlujoPedidoService $flujo): RedirectResponse
    {
        $metodo = $request->validate(['metodo' => ['required', Rule::enum(MetodoPago::class)]])['metodo'];

        return $this->accionDelCliente('pagar', $request, $pedido,
            fn () => $flujo->pagar($pedido, $request->user(), MetodoPago::from($metodo)),
            "Pago aprobado. El pedido {$pedido->numero()} pasó a la cocina.");
    }

    /** Cancelación por el cliente (RF-32), con reembolso si ya había pagado (RF-33). */
    public function cancelar(Request $request, Pedido $pedido, FlujoPedidoService $flujo): RedirectResponse
    {
        $estabaPagado = $pedido->estado === EstadoPedido::Pagado;

        return $this->accionDelCliente('cancelar', $request, $pedido,
            fn () => $flujo->cancelar($pedido, $request->user()),
            "Pedido {$pedido->numero()} cancelado.".($estabaPagado ? " Se registró el reembolso de \${$pedido->total}." : ''));
    }

    private function accionDelCliente(string $habilidad, Request $request, Pedido $pedido, \Closure $accion, string $exito): RedirectResponse
    {
        if (Gate::denies($habilidad, $pedido)) {
            // Un pedido ajeno -> 403. El suyo pero en otro estado -> mensaje claro.
            abort_unless((int) $pedido->cliente_id === (int) $request->user()->id, 403);

            return back()->with('error', "El pedido está «{$pedido->estado->etiqueta()}»: esa acción ya no es posible.");
        }

        try {
            $accion();
        } catch (PedidoException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('pedidos.show', $pedido)->with('status', $exito);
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
