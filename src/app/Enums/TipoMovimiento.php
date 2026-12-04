<?php

namespace App\Enums;

/**
 * Tipos de movimiento de inventario (regla RN-05 de la planificación).
 *
 * Cada cambio de stock queda registrado con uno de estos tipos, así se puede
 * reconstruir por qué un ingrediente tiene la cantidad que tiene.
 */
enum TipoMovimiento: string
{
    case Entrada = 'entrada';         // reabastecimiento (admin)           stock_actual  +
    case Reserva = 'reserva';         // se crea un pedido                  stock_reservado +
    case Consumo = 'consumo';         // el pedido entra en preparación     stock_actual -, stock_reservado -
    case Liberacion = 'liberacion';   // pedido cancelado/rechazado/expirado stock_reservado -
    case Ajuste = 'ajuste';           // corrección manual (merma, conteo)  stock_actual +/-

    public function etiqueta(): string
    {
        return match ($this) {
            self::Entrada => 'Entrada',
            self::Reserva => 'Reserva',
            self::Consumo => 'Consumo',
            self::Liberacion => 'Liberación',
            self::Ajuste => 'Ajuste',
        };
    }
}
