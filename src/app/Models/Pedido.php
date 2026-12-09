<?php

namespace App\Models;

use App\Enums\EstadoPedido;
use App\Enums\TipoEntrega;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un pedido de un cliente. Se crea SOLO a través de PedidoService::crear()
 * (ahí están las validaciones, los cálculos y la reserva de stock).
 */
#[Fillable(['tenant_id', 'cliente_id', 'repartidor_id', 'tipo_entrega', 'estado', 'direccion', 'notas', 'subtotal', 'costo_envio', 'total', 'expira_en'])]
class Pedido extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return [
            'tipo_entrega' => TipoEntrega::class,
            'estado' => EstadoPedido::class,
            'subtotal' => 'decimal:2',
            'costo_envio' => 'decimal:2',
            'total' => 'decimal:2',
            'expira_en' => 'datetime',
        ];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cliente_id');
    }

    public function repartidor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'repartidor_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(DetallePedido::class);
    }

    /** Reservas, consumos y liberaciones de stock de este pedido. */
    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class);
    }

    /** Cambios de estado, del más antiguo al más reciente (RF-28). */
    public function historial(): HasMany
    {
        return $this->hasMany(HistorialEstado::class)->oldest()->orderBy('id');
    }

    public function esDelivery(): bool
    {
        return $this->tipo_entrega === TipoEntrega::Delivery;
    }

    /** Número visible para el cliente: #000123 */
    public function numero(): string
    {
        return '#'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }
}
