<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Formulario de movimiento de stock sobre un ingrediente:
 * - tipo "entrada": cantidad que llegó (> 0), nota opcional.
 * - tipo "ajuste":  stock contado físicamente (>= 0), nota obligatoria (por qué cambió).
 */
class MovimientoStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tipo' => ['required', 'in:entrada,ajuste'],
            'cantidad' => ['required', 'decimal:0,2', 'max:9999999', $this->input('tipo') === 'entrada' ? 'gt:0' : 'min:0'],
            // required_if: la nota es obligatoria solo cuando es un ajuste.
            'nota' => ['nullable', 'required_if:tipo,ajuste', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'nota.required_if' => 'Explica el motivo del ajuste (merma, conteo, vencido...).',
        ];
    }
}
