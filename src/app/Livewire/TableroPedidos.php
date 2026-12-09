<?php

namespace App\Livewire;

use App\Enums\EstadoPedido;
use App\Enums\Rol;
use App\Enums\TipoEntrega;
use App\Exceptions\PedidoException;
use App\Models\Pedido;
use App\Services\FlujoPedidoService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Tablero de pedidos EN VIVO del personal (Fase 6, RF-35, RF-36).
 *
 * ¿Qué es un componente Livewire? Una clase PHP + una vista Blade que se comportan como
 * un componente interactivo SIN escribir JavaScript:
 *   - wire:poll.5s en la vista hace que cada 5 s el navegador pida al servidor volver a
 *     ejecutar render() y reemplaza solo el HTML que cambió (llegan pedidos nuevos solos).
 *   - wire:click="aceptar(12)" llama al método aceptar() de ESTA clase por AJAX.
 *
 * Seguridad: cada llamada AJAX pasa por el grupo "web" (ResolveTenant fija el restaurante
 * por el subdominio) y por los middleware persistentes (auth + rol, ver AppServiceProvider).
 * Además cada acción vuelve a preguntar a PedidoPolicy y a validar en FlujoPedidoService.
 */
class TableroPedidos extends Component
{
    /** Mensajes de la última acción (reemplazan a los "flash" de una página normal). */
    public ?string $mensaje = null;

    public ?string $error = null;

    public function render(): View
    {
        return view('livewire.tablero-pedidos', [
            'columnas' => $this->columnas(),
            'actualizado' => now()->format('H:i:s'),
        ]);
    }

    // ===== Acciones (botones). Cada una delega en FlujoPedidoService. =====

    public function aceptar(int $id): void
    {
        $this->ejecutar($id, 'aceptar', fn (Pedido $p) => $this->flujo()->aceptar($p, Auth::user()), 'aceptado: en preparación');
    }

    public function rechazar(int $id, string $motivo): void
    {
        if (blank($motivo)) {
            $this->avisar(error: 'Escribe el motivo del rechazo.');

            return;
        }

        $this->ejecutar($id, 'rechazar', fn (Pedido $p) => $this->flujo()->rechazar($p, Auth::user(), mb_substr($motivo, 0, 255)), 'rechazado');
    }

    public function marcarListo(int $id): void
    {
        $this->ejecutar($id, 'marcarListo', fn (Pedido $p) => $this->flujo()->marcarListo($p, Auth::user()), 'listo');
    }

    public function tomar(int $id): void
    {
        $this->ejecutar($id, 'tomar', fn (Pedido $p) => $this->flujo()->tomar($p, Auth::user()), 'en camino');
    }

    public function entregar(int $id): void
    {
        $this->ejecutar($id, 'entregar', fn (Pedido $p) => $this->flujo()->entregar($p, Auth::user()), 'entregado');
    }

    /**
     * Mismo criterio que TransicionPedidoController: el pedido se busca con el global
     * scope (otro restaurante = 404), la Policy decide y el servicio ejecuta.
     */
    private function ejecutar(int $id, string $habilidad, \Closure $accion, string $resultado): void
    {
        $pedido = Pedido::findOrFail($id);

        if (Gate::denies($habilidad, $pedido)) {
            // El tablero se refresca cada 5 s: lo normal es que otro compañero se adelantó.
            $this->avisar(error: "El pedido {$pedido->numero()} está «{$pedido->estado->etiqueta()}»: esa acción ya no aplica.");

            return;
        }

        try {
            $accion($pedido);
            $this->avisar(mensaje: "Pedido {$pedido->numero()} {$resultado}.");
        } catch (PedidoException $e) {
            $this->avisar(error: $e->getMessage());
        }
    }

    private function flujo(): FlujoPedidoService
    {
        return app(FlujoPedidoService::class);
    }

    private function avisar(?string $mensaje = null, ?string $error = null): void
    {
        $this->mensaje = $mensaje;
        $this->error = $error;
    }

    /**
     * Columnas del tablero según el rol (antes vivía en GestionPedidoController):
     *   - Cocina: pagados (por aceptar), en preparación y listos.
     *   - Admin: además pendientes de pago y en camino.
     *   - Repartidor (RF-36): delivery listos para tomar + SUS pedidos en camino.
     *
     * @return Collection<string, array{estado: EstadoPedido, pedidos: Collection}>
     */
    private function columnas(): Collection
    {
        $user = Auth::user();

        $estados = match (true) {
            $user->tieneRol(Rol::Admin) => [EstadoPedido::PendientePago, EstadoPedido::Pagado, EstadoPedido::EnPreparacion, EstadoPedido::Listo, EstadoPedido::EnCamino],
            $user->tieneRol(Rol::Cocina) => [EstadoPedido::Pagado, EstadoPedido::EnPreparacion, EstadoPedido::Listo],
            default => [EstadoPedido::Listo, EstadoPedido::EnCamino],
        };

        $pedidos = Pedido::query()
            ->whereIn('estado', $estados)
            ->when($user->tieneRol(Rol::Repartidor), fn ($q) => $q
                ->where('tipo_entrega', TipoEntrega::Delivery)
                ->where(fn ($q) => $q->where('estado', EstadoPedido::Listo)->orWhere('repartidor_id', $user->id)))
            ->with(['cliente', 'repartidor', 'detalles'])
            ->oldest()
            ->get()
            ->groupBy(fn (Pedido $p) => $p->estado->value);

        return collect($estados)->mapWithKeys(fn (EstadoPedido $e) => [$e->value => [
            'estado' => $e,
            'pedidos' => $pedidos->get($e->value, collect()),
        ]]);
    }
}
