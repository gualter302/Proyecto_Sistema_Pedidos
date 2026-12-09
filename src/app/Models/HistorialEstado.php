<?php

namespace App\Models;

use App\Enums\EstadoPedido;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un cambio de estado de un pedido. Lo crea únicamente FlujoPedidoService (y PedidoService al crear).
 */
#[Fillable(['tenant_id', 'pedido_id', 'user_id', 'estado_anterior', 'estado_nuevo', 'motivo'])]
class HistorialEstado extends Model
{
    use BelongsToTenant;

    protected $table = 'historial_estados';

    protected function casts(): array
    {
        return [
            'estado_anterior' => EstadoPedido::class,
            'estado_nuevo' => EstadoPedido::class,
        ];
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
