<?php

namespace App\Http\Requests;

use App\Enums\TipoEntrega;
use App\Models\Pedido;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Formato de los datos al confirmar un pedido. Las reglas del NEGOCIO (horario, mínimo,
 * stock) no van aquí: las aplica PedidoService.
 */
class ConfirmarPedidoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Pedido::class); // PedidoPolicy::create
    }

    public function rules(): array
    {
        return [
            'tipo_entrega' => ['required', Rule::enum(TipoEntrega::class)],
            'direccion' => ['nullable', 'required_if:tipo_entrega,'.TipoEntrega::Delivery->value, 'string', 'max:255'],
            'notas' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['tipo_entrega' => 'tipo de entrega', 'direccion' => 'dirección'];
    }

    public function messages(): array
    {
        return ['direccion.required_if' => 'Para delivery hace falta la dirección de entrega.'];
    }
}
