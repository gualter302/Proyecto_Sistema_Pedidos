<?php

namespace App\Livewire;

use App\Enums\EstadoPedido;
use App\Models\Pedido;
use App\Services\TiempoEstimadoService;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Seguimiento del pedido en vivo (RF-37, RF-39). Se muestra en el detalle del pedido.
 *
 * Mientras el pedido no termine, consulta cada 10 s su estado: barra de progreso,
 * tiempo estimado e historial. Cuando el estado cambia, recarga la página completa
 * para que los botones que dependen del estado (pagar, cancelar, acciones del personal)
 * también queden al día.
 */
class SeguimientoPedido extends Component
{
    /** Livewire guarda solo el id y vuelve a buscar el pedido en cada actualización
     *  (con el global scope del restaurante del subdominio). */
    public Pedido $pedido;

    /** Estado con el que se abrió la página, para detectar cambios. */
    public string $estadoVisto;

    public function mount(Pedido $pedido): void
    {
        Gate::authorize('view', $pedido);

        $this->pedido = $pedido;
        $this->estadoVisto = $pedido->estado->value;
    }

    public function render(TiempoEstimadoService $tiempos): View
    {
        $this->pedido->refresh()->load('historial.usuario');

        if ($this->pedido->estado->value !== $this->estadoVisto) {
            // $this->js(): ejecuta JavaScript en el navegador al terminar esta respuesta.
            $this->js('window.location.reload()');
        }

        return view('livewire.seguimiento-pedido', [
            'pasos' => $this->pasos(),
            'minutos' => $tiempos->minutosRestantes($this->pedido),
        ]);
    }

    /**
     * Pasos de la barra de progreso según el tipo de entrega, marcando cuáles ya pasaron.
     *
     * @return list<array{estado: EstadoPedido, hecho: bool, actual: bool}>
     */
    private function pasos(): array
    {
        $camino = [EstadoPedido::PendientePago, EstadoPedido::Pagado, EstadoPedido::EnPreparacion, EstadoPedido::Listo];
        if ($this->pedido->esDelivery()) {
            $camino[] = EstadoPedido::EnCamino;
        }
        $camino[] = EstadoPedido::Entregado;

        $alcanzados = $this->pedido->historial->map(fn ($h) => $h->estado_nuevo)->all();

        return array_map(fn (EstadoPedido $e) => [
            'estado' => $e,
            'hecho' => in_array($e, $alcanzados, true),
            'actual' => $e === $this->pedido->estado,
        ], $camino);
    }
}
