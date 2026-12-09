<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\ConfirmarPedidoRequest;
use App\Services\CarritoService;
use App\Tenancy\TenantManager;
use Illuminate\Validation\Rule;

/**
 * POST /api/pedidos. En la web los productos vienen del carrito en sesión; en la API
 * (sin sesión) vienen en el cuerpo del request:
 *
 *   { "tipo_entrega": "delivery", "direccion": "Calle 1",
 *     "items": [ { "producto_id": 3, "cantidad": 2 } ] }
 *
 * Hereda de ConfirmarPedidoRequest la autorización (solo clientes) y las reglas de
 * tipo de entrega, dirección y notas. Las reglas del negocio las sigue aplicando PedidoService.
 */
class CrearPedidoRequest extends ConfirmarPedidoRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.producto_id' => [
                'required', 'integer', 'distinct',
                // exists no usa el global scope: filtramos por restaurante a mano.
                Rule::exists('productos', 'id')->where('tenant_id', app(TenantManager::class)->id()),
            ],
            'items.*.cantidad' => ['required', 'integer', 'min:1', 'max:'.CarritoService::MAX_POR_PRODUCTO],
        ];
    }

    public function attributes(): array
    {
        return parent::attributes() + [
            'items.*.producto_id' => 'producto',
            'items.*.cantidad' => 'cantidad',
        ];
    }
}
