<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Pedido en la API (Fase 7). Las relaciones (detalles, historial, pagos) solo salen si el
 * controlador las cargó (whenLoaded): el listado va liviano y el detalle va completo.
 *
 * @mixin \App\Models\Pedido
 */
class PedidoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'numero' => $this->numero(),
            'estado' => $this->estado->value,
            'estado_etiqueta' => $this->estado->etiqueta(),
            'tipo_entrega' => $this->tipo_entrega->value,
            'direccion' => $this->direccion,
            'notas' => $this->notas,
            'subtotal' => $this->subtotal,
            'costo_envio' => $this->costo_envio,
            'total' => $this->total,
            'expira_en' => $this->expira_en?->toIso8601String(),
            'creado_en' => $this->created_at?->toIso8601String(),
            'cliente' => new UsuarioResource($this->whenLoaded('cliente')),
            'repartidor' => new UsuarioResource($this->whenLoaded('repartidor')),
            'detalles' => $this->whenLoaded('detalles', fn () => $this->detalles->map(fn ($d) => [
                'producto_id' => $d->producto_id,
                'nombre' => $d->nombre_producto,
                'cantidad' => $d->cantidad,
                'precio_unitario' => $d->precio_unitario,
                'subtotal' => $d->subtotal,
            ])),
            'historial' => $this->whenLoaded('historial', fn () => $this->historial->map(fn ($h) => [
                'estado' => $h->estado_nuevo->value,
                'motivo' => $h->motivo,
                'fecha' => $h->created_at?->toIso8601String(),
            ])),
            'pagos' => $this->whenLoaded('pagos', fn () => $this->pagos->map(fn ($p) => [
                'tipo' => $p->tipo->value,
                'metodo' => $p->metodo->value,
                'monto' => $p->monto,
                'referencia' => $p->referencia,
                'fecha' => $p->created_at?->toIso8601String(),
            ])),
        ];
    }
}
