<?php

namespace App\Models;

use App\Enums\MetodoPago;
use App\Enums\TipoPago;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un pago o reembolso de un pedido. Se crea solo a través de PagoService.
 */
#[Fillable(['tenant_id', 'pedido_id', 'user_id', 'tipo', 'metodo', 'monto', 'referencia', 'estado'])]
class Pago extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return [
            'tipo' => TipoPago::class,
            'metodo' => MetodoPago::class,
            'monto' => 'decimal:2',
        ];
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }
}
