<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\ProductoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Producto del menú (lo que el cliente pide). Su receta dice qué ingredientes consume.
 */
#[Fillable(['categoria_id', 'nombre', 'descripcion', 'precio', 'imagen', 'disponible', 'tenant_id'])]
class Producto extends Model
{
    /** @use HasFactory<ProductoFactory> */
    use BelongsToTenant, HasFactory;

    protected function casts(): array
    {
        return [
            'precio' => 'decimal:2',   // llega como string "8.50": exacto, sin errores de float
            'disponible' => 'boolean',
        ];
    }

    /** Relación inversa: el producto pertenece a una categoría. */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    /**
     * Relación muchos a muchos a través de la tabla pivote "recetas".
     * withPivot('cantidad') permite leer $ingrediente->pivot->cantidad.
     */
    public function ingredientes(): BelongsToMany
    {
        return $this->belongsToMany(Ingrediente::class, 'recetas')
            ->withPivot('cantidad')
            ->withTimestamps();
    }

    /** Líneas de pedidos donde se vendió este producto. */
    public function detallesPedido(): HasMany
    {
        return $this->hasMany(DetallePedido::class);
    }

    /** URL pública de la imagen (o null si no tiene). Uso en vistas: $producto->urlImagen() */
    public function urlImagen(): ?string
    {
        return $this->imagen
            ? route('productos.imagen', ['producto' => $this, 'v' => $this->updated_at?->timestamp]) // ?v= evita caché vieja al cambiarla
            : null;
    }

    public function scopeDisponibles(Builder $query): void
    {
        $query->where('disponible', true);
    }

    /**
     * ¿Cuántas unidades de este producto se pueden preparar con el stock disponible?
     * Es el mínimo, entre todos sus ingredientes, de (disponible / cantidad por unidad).
     *
     * Ej: Pizza Margarita lleva 200 g de queso y hay 1000 g libres -> 5 pizzas;
     *     lleva 1 masa y hay 3 masas -> 3 pizzas.  Resultado: 3.
     *
     * Un producto sin receta (sin ingredientes) no tiene límite de stock: devuelve null.
     */
    public function porcionesDisponibles(): ?int
    {
        $ingredientes = $this->ingredientes;

        if ($ingredientes->isEmpty()) {
            return null;
        }

        return (int) $ingredientes
            ->map(fn (Ingrediente $i) => floor($i->stockDisponible() / $i->pivot->cantidad))
            ->min();
    }
}
