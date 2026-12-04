<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\CategoriaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Categoría del menú. Pertenece a un restaurante (BelongsToTenant).
 */
#[Fillable(['nombre', 'descripcion', 'orden', 'activo', 'tenant_id'])]
class Categoria extends Model
{
    /** @use HasFactory<CategoriaFactory> */
    use BelongsToTenant, HasFactory;

    protected function casts(): array
    {
        return [
            'orden' => 'integer',
            'activo' => 'boolean',
        ];
    }

    /** Relación 1 a muchos: una categoría tiene muchos productos. */
    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class);
    }

    /**
     * Scope local: Categoria::activas()->get()
     * Un "scope" es un filtro reutilizable que se llama como método.
     */
    public function scopeActivas(Builder $query): void
    {
        $query->where('activo', true)->orderBy('orden')->orderBy('nombre');
    }
}
