<?php

namespace App\Exceptions;

use App\Enums\EstadoPedido;

/**
 * Se intentó un cambio de estado que la máquina de estados no permite (RF-22).
 * Ej: pasar un pedido ENTREGADO a EN_PREPARACION, o "tomar" un pedido de retiro.
 */
class TransicionInvalidaException extends PedidoException
{
    public static function entre(EstadoPedido $desde, EstadoPedido $hacia): self
    {
        return new self("Un pedido «{$desde->etiqueta()}» no puede pasar a «{$hacia->etiqueta()}».");
    }
}
