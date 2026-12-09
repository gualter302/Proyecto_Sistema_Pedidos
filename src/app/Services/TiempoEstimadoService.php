<?php

namespace App\Services;

use App\Enums\EstadoPedido;
use App\Models\Pedido;

/**
 * Tiempo estimado de entrega según la carga de la cocina (RF-39).
 *
 * Modelo simple y explicable (no es inteligencia artificial):
 *
 *   minutos = preparación base
 *           + minutos extra por cada pedido que la cocina debe atender ANTES que este
 *           + tiempo de reparto (solo delivery)
 *
 * "Antes que este" = pedidos del mismo restaurante pagados o en preparación que llegaron
 * primero (la cocina atiende por orden de llegada, igual que en el tablero).
 */
class TiempoEstimadoService
{
    public const PREPARACION_BASE = 15;   // minutos que toma preparar un pedido sin cola

    public const POR_PEDIDO_EN_COLA = 5;  // minutos extra por cada pedido adelante

    public const REPARTO = 20;            // minutos del repartidor hasta la dirección

    /**
     * Minutos que faltan (aprox.) para que el cliente tenga su pedido.
     * null = no aplica (pedido terminado, cancelado, etc.). 0 = ya está listo para retirar.
     */
    public function minutosRestantes(Pedido $pedido): ?int
    {
        $reparto = $pedido->esDelivery() ? self::REPARTO : 0;

        return match ($pedido->estado) {
            // Antes de pagar todavía no entra a la cola: estimamos como si pagara ahora.
            EstadoPedido::PendientePago => $this->cocina($this->enCocina()) + $reparto,
            EstadoPedido::Pagado, EstadoPedido::EnPreparacion => $this->cocina($this->enCocina($pedido)) + $reparto,
            EstadoPedido::Listo => $reparto,                 // retiro: 0 = ya puede pasar a buscarlo
            EstadoPedido::EnCamino => (int) ceil(self::REPARTO / 2),
            default => null,
        };
    }

    private function cocina(int $pedidosAdelante): int
    {
        return self::PREPARACION_BASE + self::POR_PEDIDO_EN_COLA * $pedidosAdelante;
    }

    /** Pedidos en la cola de la cocina (pagados o en preparación) que llegaron antes que $pedido. */
    private function enCocina(?Pedido $pedido = null): int
    {
        return Pedido::query()   // global scope: solo el restaurante actual
            ->whereIn('estado', [EstadoPedido::Pagado, EstadoPedido::EnPreparacion])
            ->when($pedido, fn ($q) => $q->where('id', '<', $pedido->id))
            ->count();
    }
}
