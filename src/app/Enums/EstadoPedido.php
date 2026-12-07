<?php

namespace App\Enums;

/**
 * Estados del ciclo de vida de un pedido (sección 7 de la planificación).
 *
 * En esta fase solo se usa PendientePago (el pedido recién creado). Las reglas de
 * qué estado puede pasar a cuál (máquina de estados) llegan en la Fase 4.
 */
enum EstadoPedido: string
{
    case PendientePago = 'pendiente_pago';
    case Pagado = 'pagado';
    case EnPreparacion = 'en_preparacion';
    case Listo = 'listo';
    case EnCamino = 'en_camino';
    case Entregado = 'entregado';
    case Cancelado = 'cancelado';
    case Rechazado = 'rechazado';
    case Expirado = 'expirado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::PendientePago => 'Pendiente de pago',
            self::Pagado => 'Pagado',
            self::EnPreparacion => 'En preparación',
            self::Listo => 'Listo',
            self::EnCamino => 'En camino',
            self::Entregado => 'Entregado',
            self::Cancelado => 'Cancelado',
            self::Rechazado => 'Rechazado',
            self::Expirado => 'Expirado',
        };
    }

    /** Estados finales: el pedido ya no cambia más. */
    public function esFinal(): bool
    {
        return in_array($this, [self::Entregado, self::Cancelado, self::Rechazado, self::Expirado], true);
    }

    /** Clases de Tailwind para la "etiqueta" de color en las vistas. */
    public function color(): string
    {
        return match ($this) {
            self::PendientePago => 'bg-amber-50 text-amber-700',
            self::Pagado, self::EnPreparacion, self::Listo, self::EnCamino => 'bg-indigo-50 text-indigo-700',
            self::Entregado => 'bg-green-50 text-green-700',
            self::Cancelado, self::Rechazado, self::Expirado => 'bg-gray-100 text-gray-600',
        };
    }
}
