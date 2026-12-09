<?php

namespace App\Models;

use App\Enums\TipoMovimiento;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un movimiento de inventario (auditoría de cada cambio de stock).
 */
#[Fillable(['ingrediente_id', 'user_id', 'pedido_id', 'tipo', 'cantidad', 'nota', 'tenant_id'])]
class MovimientoInventario extends Model
{
    use BelongsToTenant;

    /**
     * Laravel deduce el nombre de la tabla en inglés ("movimiento_inventarios").
     * Como la nuestra se llama distinto, la indicamos a mano.
     */
    protected $table = 'movimientos_inventario';

    protected function casts(): array
    {
        return [
            'tipo' => TipoMovimiento::class,
            'cantidad' => 'decimal:2',
        ];
    }

    public function ingrediente(): BelongsTo
    {
        return $this->belongsTo(Ingrediente::class);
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
