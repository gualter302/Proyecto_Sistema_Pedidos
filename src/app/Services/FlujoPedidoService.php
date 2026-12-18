<?php

namespace App\Services;

use App\Enums\EstadoPedido;
use App\Jobs\GenerarComprobantePedido;
use App\Enums\MetodoPago;
use App\Exceptions\PedidoException;
use App\Exceptions\TransicionInvalidaException;
use App\Models\Pedido;
use App\Models\User;
use App\Notifications\EstadoPedidoCambiado;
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
 * Fase 5: pagar(), cancelar() y expirar() usan el mismo cambiarEstado(); los cobros y
 * devoluciones se registran con PagoService dentro de la misma transacción.
 */
class FlujoPedidoService
{
    public function __construct(
        private InventarioService $inventario,
        private PagoService $pagos,
    ) {}

    /**
     * El cliente paga su pedido pendiente (RF-30). Pasarela simulada: se aprueba siempre,
     * salvo que el plazo de 15 minutos ya haya vencido (RN-06).
     */
    public function pagar(Pedido $pedido, User $cliente, MetodoPago $metodo): Pedido
    {
        $pagado = $this->cambiarEstado($pedido, EstadoPedido::Pagado, $cliente, efecto: function (Pedido $p) use ($cliente, $metodo) {
            if ($p->plazoVencido()) {
                throw new PedidoException('El plazo para pagar este pedido venció. Haz un pedido nuevo.');
            }

            $this->pagos->registrarPago($p, $metodo, $cliente);
        });

        // Fase 9: el comprobante PDF se arma en segundo plano (cola en Redis, contenedor worker).
        GenerarComprobantePedido::dispatch($pagado)->afterCommit();

        return $pagado;
    }

    /**
     * El cliente cancela su pedido (RF-32). La máquina de estados solo lo permite desde
     * PENDIENTE_PAGO o PAGADO (RN-07): una vez en preparación ya no se puede.
     * Se libera el stock y, si ya había pagado, se le devuelve el 100 % (RF-33).
     */
    public function cancelar(Pedido $pedido, User $cliente, ?string $motivo = null): Pedido
    {
        return $this->cambiarEstado($pedido, EstadoPedido::Cancelado, $cliente, $motivo ?: 'Cancelado por el cliente', function (Pedido $p) use ($cliente) {
            $this->inventario->liberar($p, $cliente);
            $this->pagos->reembolsar($p, $cliente);
        });
    }

    /**
     * El sistema expira un pedido que no se pagó a tiempo (RF-31, RN-06) y libera su stock (RF-34).
     * Lo llama el comando programado pedidos:expirar (paso 5.2). Usuario null = sistema.
     */
    public function expirar(Pedido $pedido): Pedido
    {
        return $this->cambiarEstado($pedido, EstadoPedido::Expirado, null, 'Sin pago dentro del plazo', function (Pedido $p) {
            if (! $p->plazoVencido()) {
                throw new PedidoException("El pedido {$p->numero()} todavía está dentro del plazo de pago.");
            }

            $this->inventario->liberar($p);
        });
    }

    /** Cocina acepta un pedido pagado: empieza a prepararlo y se DESCUENTA el stock (RF-24, RF-29). */
    public function aceptar(Pedido $pedido, User $usuario): Pedido
    {
        return $this->cambiarEstado($pedido, EstadoPedido::EnPreparacion, $usuario, efecto: function (Pedido $p) use ($usuario) {
            $this->inventario->consumir($p, $usuario);
        });
    }

    /**
     * Cocina rechaza un pedido pagado, con motivo obligatorio (RF-24).
     * Se LIBERA el stock y se REEMBOLSA el 100 % de lo pagado (RN-08).
     */
    public function rechazar(Pedido $pedido, User $usuario, string $motivo): Pedido
    {
        if (blank($motivo)) {
            throw new PedidoException('Para rechazar un pedido hay que indicar el motivo.');
        }

        return $this->cambiarEstado($pedido, EstadoPedido::Rechazado, $usuario, $motivo, function (Pedido $p) use ($usuario) {
            $this->inventario->liberar($p, $usuario);
            $this->pagos->reembolsar($p, $usuario);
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
                'tenant_id' => $fila->tenant_id, // explícito: el comando de expiración corre sin subdominio
                'user_id' => $usuario?->id,
                'estado_anterior' => $anterior,
                'estado_nuevo' => $nuevo,
                'motivo' => $motivo,
            ]);

            return $fila;
        });

        // El objeto que recibimos queda al día (igual que en InventarioService).
        $pedido->setRawAttributes($actualizado->getAttributes(), true);

        // RF-38: avisar al cliente, DESPUÉS de confirmar la transacción (si algo fallaba
        // arriba no llegamos aquí, así nunca se notifica un cambio que no ocurrió).
        // No se le avisa de lo que él mismo hizo (pagar, cancelar).
        if ((int) $usuario?->id !== (int) $actualizado->cliente_id) {
            $actualizado->cliente?->notify(new EstadoPedidoCambiado($actualizado, $motivo));
        }

        return $pedido;
    }
}
