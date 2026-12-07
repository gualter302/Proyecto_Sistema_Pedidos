<?php

namespace App\Enums;

/**
 * Estados del ciclo de vida de un pedido (sección 7 de la planificación).
 *
 * Un pedido nace en PendientePago (Fase 3). Qué estado puede pasar a cuál lo define
 * siguientes() (Fase 4); quién puede hacerlo lo define PedidoPolicy.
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

    /**
     * MÁQUINA DE ESTADOS (RF-22): a qué estados se puede pasar desde este.
     * Es la tabla de la sección 7 de la planificación escrita en código.
     * Cualquier transición que no esté aquí es rechazada por FlujoPedidoService.
     *
     * @return list<self>
     */
    public function siguientes(): array
    {
        return match ($this) {
            self::PendientePago => [self::Pagado, self::Expirado, self::Cancelado],
            self::Pagado => [self::EnPreparacion, self::Rechazado, self::Cancelado],
            self::EnPreparacion => [self::Listo],
            self::Listo => [self::EnCamino, self::Entregado],   // delivery -> en camino; retiro -> entregado
            self::EnCamino => [self::Entregado],
            self::Entregado, self::Cancelado, self::Rechazado, self::Expirado => [],
        };
    }

    public function puedePasarA(self $nuevo): bool
    {
        return in_array($nuevo, $this->siguientes(), true);
    }

    /** Estados finales: el pedido ya no cambia más. */
    public function esFinal(): bool
    {
        return $this->siguientes() === [];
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
