<?php

namespace App\Notifications;

use App\Enums\EstadoPedido;
use App\Models\Pedido;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso al cliente de que su pedido cambió de estado (RF-38).
 *
 * Canales:
 *   - "database": se guarda en la tabla notifications y la campana del menú
 *     (componente Livewire CampanaNotificaciones) la muestra.
 *   - "mail" (Fase 9): correo al cliente. En este proyecto MAIL_MAILER=log, así que el
 *     correo se escribe en el log del worker (no hay servidor SMTP real).
 *
 * Fase 9: implementa ShouldQueue, así que NO se envía dentro del request: se encola en
 * Redis y la procesa el contenedor "worker". Quien acepta un pedido no espera al correo.
 *
 * Guardamos el id del pedido y NO una URL: la notificación puede crearla el comando
 * de expiración, que corre sin subdominio; la URL se arma al mostrarla, ya en el
 * subdominio del restaurante.
 */
class EstadoPedidoCambiado extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Estado en el momento del cambio: el worker recarga el pedido desde la base y,
     *  si la cocina ya lo avanzó otra vez, $pedido->estado sería el más nuevo. */
    public EstadoPedido $estado;

    public function __construct(
        public Pedido $pedido,
        public ?string $motivo = null,
    ) {
        $this->estado = $pedido->estado;
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /** Correo al cliente con el nuevo estado. */
    public function toMail(object $notifiable): MailMessage
    {
        $correo = (new MailMessage)
            ->subject("Pedido {$this->pedido->numero()}: {$this->estado->etiqueta()}")
            ->greeting("Hola, {$notifiable->name}")
            ->line(self::mensaje($this->estado, $this->pedido->numero()));

        return $this->motivo ? $correo->line("Motivo: {$this->motivo}") : $correo;
    }

    /** Lo que se guarda en la columna data (JSON). */
    public function toArray(object $notifiable): array
    {
        return [
            'pedido_id' => $this->pedido->id,
            'numero' => $this->pedido->numero(),
            'estado' => $this->estado->value,
            'mensaje' => self::mensaje($this->estado, $this->pedido->numero()),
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
