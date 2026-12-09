<?php

namespace App\Livewire;

use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Campana de notificaciones del cliente en el menú superior (Fase 6, RF-38).
 *
 * Lee las notificaciones que FlujoPedidoService guarda en la tabla "notifications"
 * (canal database de Laravel) y cada 15 s vuelve a consultar si hay nuevas.
 * Laravel ya trae todo lo necesario en el modelo User (trait Notifiable):
 *   $user->notifications, $user->unreadNotifications, $notificacion->markAsRead().
 *
 * Las notificaciones son de cada usuario (notifiable_id), así que no hace falta filtrar
 * por tenant: un cliente pertenece a un solo restaurante.
 */
class CampanaNotificaciones extends Component
{
    /** Cuántas notificaciones recientes se muestran en el desplegable. */
    public const CANTIDAD = 8;

    public function render(): View
    {
        $user = Auth::user();

        return view('livewire.campana-notificaciones', [
            'sinLeer' => $user->unreadNotifications()->count(),
            'notificaciones' => $user->notifications()->limit(self::CANTIDAD)->get(),
        ]);
    }

    /**
     * Clic en una notificación: se marca como leída y se va al pedido.
     * Se busca DENTRO de las notificaciones del usuario: no puede marcar las de otro.
     */
    public function abrir(string $id): void
    {
        $notificacion = Auth::user()->notifications()->findOrFail($id);
        $notificacion->markAsRead();

        // La URL se arma aquí (ya en el subdominio del restaurante), no al crear la notificación.
        $this->redirectRoute('pedidos.show', $notificacion->data['pedido_id']);
    }

    public function marcarTodasLeidas(): void
    {
        Auth::user()->unreadNotifications->markAsRead();
    }
}
