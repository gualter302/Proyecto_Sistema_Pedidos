<?php

namespace App\Models;

use App\Enums\UnidadMedida;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\IngredienteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ingrediente (materia prima) con su stock.
 *
 * stock_actual y stock_reservado NO se modifican directamente desde controladores:
 * en el paso 2.4 y la Fase 3 lo hará un servicio de inventario que además
 * registra el movimiento y usa transacciones.
 */
#[Fillable(['nombre', 'unidad', 'stock_actual', 'stock_reservado', 'stock_minimo', 'tenant_id'])]
class Ingrediente extends Model
{
    /** @use HasFactory<IngredienteFactory> */
    use BelongsToTenant, HasFactory;

    protected function casts(): array
    {
        return [
            'unidad' => UnidadMedida::class,
            'stock_actual' => 'decimal:2',
            'stock_reservado' => 'decimal:2',
            'stock_minimo' => 'decimal:2',
        ];
    }

    /** Productos que usan este ingrediente (la otra cara de la receta). */
    public function productos(): BelongsToMany
    {
        return $this->belongsToMany(Producto::class, 'recetas')
            ->withPivot('cantidad')
            ->withTimestamps();
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class);
    }

    /** Lo que se puede usar para pedidos nuevos: lo que hay menos lo ya comprometido. */
    public function stockDisponible(): float
    {
        return (float) $this->stock_actual - (float) $this->stock_reservado;
    }

    public function estaBajoStock(): bool
    {
        return $this->stockDisponible() <= (float) $this->stock_minimo;
    }

    /** Ingrediente::bajoStock()->get() -> los que necesitan reabastecerse (RF-14). */
    public function scopeBajoStock(Builder $query): void
    {
        $query->whereRaw('stock_actual - stock_reservado <= stock_minimo');
    }
}
