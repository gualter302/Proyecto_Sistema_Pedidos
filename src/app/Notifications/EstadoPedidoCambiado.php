<?php

namespace App\Notifications;

use App\Enums\EstadoPedido;
use App\Models\Pedido;
use Illuminate\Notifications\Notification;

/**
 * Aviso al cliente de que su pedido cambió de estado (RF-38).
 *
 * Canal "database": se guarda en la tabla notifications y la campana del menú
 * (componente Livewire CampanaNotificaciones) la muestra. Para enviarla también por
 * correo bastaría agregar 'mail' en via() y un método toMail().
 *
 * Guardamos el id del pedido y NO una URL: la notificación puede crearla el comando
 * de expiración, que corre sin subdominio; la URL se arma al mostrarla, ya en el
 * subdominio del restaurante.
 */
class EstadoPedidoCambiado extends Notification
{
    public function __construct(
        private Pedido $pedido,
        private ?string $motivo = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** Lo que se guarda en la columna data (JSON). */
    public function toArray(object $notifiable): array
    {
        return [
            'pedido_id' => $this->pedido->id,
            'numero' => $this->pedido->numero(),
            'estado' => $this->pedido->estado->value,
            'mensaje' => self::mensaje($this->pedido->estado, $this->pedido->numero()),
            'motivo' => $this->motivo,
        ];
    }

    /** Texto amigable para el cliente según el nuevo estado. */
    public static function mensaje(EstadoPedido $estado, string $numero): string
    {
        return match ($estado) {
            EstadoPedido::Pagado => "Recibimos el pago de tu pedido {$numero}.",
            EstadoPedido::EnPreparacion => "¡La cocina está preparando tu pedido {$numero}!",
            EstadoPedido::Listo => "Tu pedido {$numero} está listo.",
            EstadoPedido::EnCamino => "Tu pedido {$numero} va en camino.",
            EstadoPedido::Entregado => "Tu pedido {$numero} fue entregado. ¡Buen provecho!",
            EstadoPedido::Rechazado => "El restaurante rechazó tu pedido {$numero}. Se registró el reembolso.",
            EstadoPedido::Cancelado => "Tu pedido {$numero} fue cancelado.",
            EstadoPedido::Expirado => "Tu pedido {$numero} expiró por falta de pago.",
            EstadoPedido::PendientePago => "Tu pedido {$numero} está pendiente de pago.",
        };
    }
}
