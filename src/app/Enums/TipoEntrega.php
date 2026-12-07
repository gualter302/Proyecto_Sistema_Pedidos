<?php

namespace App\Enums;

/**
 * Cómo recibe el cliente su pedido (RF-17).
 * Delivery: necesita dirección, paga envío y debe llegar al monto mínimo (RN-03).
 * Retiro: el cliente lo recoge en el local, sin envío.
 */
enum TipoEntrega: string
{
    case Delivery = 'delivery';
    case Retiro = 'retiro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Delivery => 'Delivery',
            self::Retiro => 'Retiro en el local',
        };
    }
}
