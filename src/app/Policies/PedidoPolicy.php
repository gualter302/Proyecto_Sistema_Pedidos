<?php

namespace App\Policies;

use App\Enums\EstadoPedido;
use App\Enums\Rol;
use App\Models\Pedido;
use App\Models\User;

/**
 * Quién puede hacer qué con un pedido (permisos por rol).
 *
 * Laravel la encuentra sola por convención de nombres (Pedido -> PedidoPolicy) y se usa con
 * $this->authorize('view', $pedido), @can('view', $pedido) o Gate::allows(...).
 *
 * Fase 3: ver y crear. Fase 4: una habilidad por transición (aceptar, rechazar, marcarListo, tomar, entregar).
 * Fase 5: pagar y cancelar (cliente dueño del pedido).
 * El aislamiento entre restaurantes ya lo da el global scope: aquí solo miramos el rol.
 */
class PedidoPolicy
{
    /** El cliente ve SOLO sus pedidos; el personal del restaurante ve todos. */
    public function view(User $user, Pedido $pedido): bool
    {
        return $user->tieneRol(Rol::Cliente)
            ? (int) $pedido->cliente_id === (int) $user->id
            : $user->rol->esPersonal();
    }

    /** Solo los clientes hacen pedidos. */
    public function create(User $user): bool
    {
        return $user->tieneRol(Rol::Cliente);
    }

    // ===== Transiciones (Fase 4, RF-23) =====
    // Cada método responde "¿este usuario puede hacer ESTA acción sobre ESTE pedido ahora?".
    // Mira el rol y también el estado, así las vistas usan @can('aceptar', $pedido) para
    // mostrar solo los botones que tienen sentido. FlujoPedidoService vuelve a validar el
    // estado dentro de la transacción (por si cambió entre que se mostró el botón y el clic).
    // El admin puede hacer lo de cocina (supervisa el restaurante); repartir es solo del repartidor.

    /** Cocina acepta un pedido pagado. */
    public function aceptar(User $user, Pedido $pedido): bool
    {
        return $this->esCocina($user) && $pedido->estado === EstadoPedido::Pagado;
    }

    /** Cocina rechaza un pedido pagado. */
    public function rechazar(User $user, Pedido $pedido): bool
    {
        return $this->aceptar($user, $pedido);
    }

    /** Cocina marca como listo lo que está preparando. */
    public function marcarListo(User $user, Pedido $pedido): bool
    {
        return $this->esCocina($user) && $pedido->estado === EstadoPedido::EnPreparacion;
    }

    /** Un repartidor toma un pedido de delivery listo. */
    public function tomar(User $user, Pedido $pedido): bool
    {
        return $user->tieneRol(Rol::Repartidor)
            && $pedido->estado === EstadoPedido::Listo
            && $pedido->esDelivery();
    }

    /**
     * Entregar: en delivery solo el repartidor ASIGNADO; en retiro, la cocina
     * (el cliente pasa por el local y se lo entregan en el mostrador).
     */
    public function entregar(User $user, Pedido $pedido): bool
    {
        if ($pedido->esDelivery()) {
            return $user->tieneRol(Rol::Repartidor)
                && $pedido->estado === EstadoPedido::EnCamino
                && (int) $pedido->repartidor_id === (int) $user->id;
        }

        return $this->esCocina($user) && $pedido->estado === EstadoPedido::Listo;
    }

    // ===== Acciones del cliente (Fase 5) =====

    /** Solo el dueño paga, y solo mientras está pendiente de pago. */
    public function pagar(User $user, Pedido $pedido): bool
    {
        return $this->esDueno($user, $pedido) && $pedido->estado === EstadoPedido::PendientePago;
    }

    /** RN-07: el cliente cancela solo antes de que la cocina empiece (pendiente de pago o pagado). */
    public function cancelar(User $user, Pedido $pedido): bool
    {
        return $this->esDueno($user, $pedido)
            && in_array($pedido->estado, [EstadoPedido::PendientePago, EstadoPedido::Pagado], true);
    }

    private function esDueno(User $user, Pedido $pedido): bool
    {
        return $user->tieneRol(Rol::Cliente) && (int) $pedido->cliente_id === (int) $user->id;
    }

    private function esCocina(User $user): bool
    {
        return $user->tieneRol(Rol::Cocina, Rol::Admin);
    }
}
