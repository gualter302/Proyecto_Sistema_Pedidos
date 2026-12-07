<?php

namespace App\Policies;

use App\Enums\Rol;
use App\Models\Pedido;
use App\Models\User;

/**
 * Quién puede hacer qué con un pedido (permisos por rol).
 *
 * Laravel la encuentra sola por convención de nombres (Pedido -> PedidoPolicy) y se usa con
 * $this->authorize('view', $pedido), @can('view', $pedido) o Gate::allows(...).
 *
 * Fase 3: ver y crear. En la Fase 4 se agregarán las transiciones (aceptar, preparar, entregar...).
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
}
