<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Producto del menú en la API (Fase 7).
 *
 * Un API Resource decide QUÉ campos salen en el JSON. Así nunca se expone por accidente
 * una columna interna (tenant_id, timestamps) y el formato queda estable aunque la tabla cambie.
 *
 * @mixin \App\Models\Producto
 */
class ProductoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'precio' => $this->precio,
            'imagen_url' => $this->urlImagen(),
            // Calculado con el stock de sus ingredientes (null = sin receta, sin límite).
            'porciones_disponibles' => $this->whenLoaded('ingredientes', fn () => $this->porcionesDisponibles()),
        ];
    }
}
