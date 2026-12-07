<?php

namespace App\Services;

use App\Enums\EstadoPedido;
use App\Exceptions\PedidoException;
use App\Exceptions\TransicionInvalidaException;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Flujo del pedido: la máquina de estados en acción (Fase 4, RF-22 a RF-29).
 *
 * Reparto de responsabilidades:
 *   - EstadoPedido::siguientes()  -> QUÉ transiciones existen.
 *   - PedidoPolicy                -> QUIÉN puede ejecutarlas (lo revisa el controlador).
 *   - Este servicio               -> las EJECUTA: valida la transición, aplica el efecto
 *                                    en el stock y deja el registro en el historial.
 *
 * La Fase 5 agregará pagar(), cancelar() y expirar() usando el mismo cambiarEstado().
 */
class FlujoPedidoService
{
    public function __construct(private InventarioService $inventario) {}

    /** Cocina acepta un pedido pagado: empieza a prepararlo y se DESCUENTA el stock (RF-24, RF-29). */
    public function aceptar(Pedido $pedido, User $usuario): Pedido
    {
        return $this->cambiarEstado($pedido, EstadoPedido::EnPreparacion, $usuario, efecto: function (Pedido $p) use ($usuario) {
            $this->inventario->consumir($p, $usuario);
        });
    }

    /**
     * Cocina rechaza un pedido pagado, con motivo obligatorio (RF-24). Se LIBERA el stock.
     * El reembolso (RN-08) se registrará en la Fase 5, cuando exista la tabla pagos.
     */
    public function rechazar(Pedido $pedido, User $usuario, string $motivo): Pedido
    {
        if (blank($motivo)) {
            throw new PedidoException('Para rechazar un pedido hay que indicar el motivo.');
        }

        return $this->cambiarEstado($pedido, EstadoPedido::Rechazado, $usuario, $motivo, function (Pedido $p) use ($usuario) {
            $this->inventario->liberar($p, $usuario);
        });
    }

    /** Cocina terminó de prepararlo (RF-25). */
    public function marcarListo(Pedido $pedido, User $usuario): Pedido
    {
        return $this->cambiarEstado($pedido, EstadoPedido::Listo, $usuario);
    }

    /** Un repartidor toma un pedido de delivery listo y sale a entregarlo (RF-26, RN-09). */
    public function tomar(Pedido $pedido, User $repartidor): Pedido
    {
        return $this->cambiarEstado($pedido, EstadoPedido::EnCamino, $repartidor, efecto: function (Pedido $p) use ($repartidor) {
            if (! $p->esDelivery()) {
                throw new TransicionInvalidaException('Un pedido de retiro en el local no se reparte.');
            }

            // RN-09: un repartidor lleva un solo pedido a la vez. Se consulta DENTRO de la
            // transacción para que dos clics simultáneos no le asignen dos pedidos.
            $ocupado = Pedido::where('repartidor_id', $repartidor->id)
                ->where('estado', EstadoPedido::EnCamino)
                ->lockForUpdate()
                ->exists();

            if ($ocupado) {
                throw new PedidoException('Ya tienes un pedido en camino. Entrégalo antes de tomar otro.');
            }

            $p->repartidor_id = $repartidor->id;
        });
    }

    /**
     * Pedido entregado (RF-26, RF-27).
     * Delivery: desde EN_CAMINO. Retiro en el local: desde LISTO (el cliente lo recogió).
     */
    public function entregar(Pedido $pedido, User $usuario): Pedido
    {
        return $this->cambiarEstado($pedido, EstadoPedido::Entregado, $usuario, efecto: function (Pedido $p) {
            if ($p->esDelivery() && $p->estado !== EstadoPedido::EnCamino) {
                throw new TransicionInvalidaException('Un pedido de delivery debe estar en camino para entregarse.');
            }
        });
    }

    /**
     * Ejecuta UNA transición de forma segura. Pasos, todos dentro de la misma transacción:
     *
     * 1. Bloquea la fila del pedido (lockForUpdate) y la vuelve a leer. Si la cocina y el
     *    cliente actúan al mismo tiempo, el segundo ve el estado ya cambiado y es rechazado.
     * 2. Verifica que la máquina de estados permita pasar del estado actual al nuevo.
     * 3. Aplica el efecto propio de la transición (stock, repartidor, validaciones extra).
     * 4. Guarda el nuevo estado y agrega la fila al historial (quién, cuándo, desde, hacia, motivo).
     *
     * Si algo falla, se deshace todo: no hay estado nuevo sin historial ni stock a medias.
     *
     * @param  ?User  $usuario  null = lo hizo el sistema (ej: expiración automática)
     * @param  ?callable(Pedido): void  $efecto
     *
     * @throws PedidoException
     */
    public function cambiarEstado(Pedido $pedido, EstadoPedido $nuevo, ?User $usuario, ?string $motivo = null, ?callable $efecto = null): Pedido
    {
        $actualizado = DB::transaction(function () use ($pedido, $nuevo, $usuario, $motivo, $efecto) {
            $fila = Pedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $anterior = $fila->estado;

            if (! $anterior->puedePasarA($nuevo)) {
                throw TransicionInvalidaException::entre($anterior, $nuevo);
            }

            if ($efecto) {
                $efecto($fila);
            }

            $fila->estado = $nuevo;
            $fila->save();

            $fila->historial()->create([
                'user_id' => $usuario?->id,
                'estado_anterior' => $anterior,
                'estado_nuevo' => $nuevo,
                'motivo' => $motivo,
            ]);

            return $fila;
        });

        // El objeto que recibimos queda al día (igual que en InventarioService).
        $pedido->setRawAttributes($actualizado->getAttributes(), true);

        return $pedido;
    }
}
