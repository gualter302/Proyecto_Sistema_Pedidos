<?php

namespace App\Enums;

/**
 * Métodos de pago SIMULADOS (RF-30). No hay pasarela real ni se piden datos de tarjeta:
 * el sistema registra el cobro como aprobado. En un proyecto real aquí se conectaría
 * una pasarela (Stripe, PayPhone, Kushki...) y el estado vendría de su respuesta.
 */
enum MetodoPago: string
{
    case Tarjeta = 'tarjeta';
    case Transferencia = 'transferencia';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Tarjeta => 'Tarjeta (simulada)',
            self::Transferencia => 'Transferencia (simulada)',
        };
    }
}
