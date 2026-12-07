<?php

namespace App\Enums;

/**
 * Un registro de la tabla pagos es un cobro o una devolución.
 * Nunca se borra un pago al cancelar: se agrega un reembolso (contabilidad de doble registro).
 */
enum TipoPago: string
{
    case Pago = 'pago';
    case Reembolso = 'reembolso';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pago => 'Pago',
            self::Reembolso => 'Reembolso',
        };
    }
}
