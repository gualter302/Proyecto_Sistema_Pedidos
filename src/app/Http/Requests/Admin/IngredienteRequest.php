<?php

namespace App\Http\Requests\Admin;

use App\Enums\UnidadMedida;
use App\Tenancy\TenantManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Datos de un ingrediente. El stock NO se edita aquí:
 * - al crear se puede indicar un stock inicial (se registra como "entrada");
 * - después solo cambia con entradas y ajustes (InventarioService).
 * La unidad tampoco se cambia después de crear: las recetas ya usan esa unidad.
 */
class IngredienteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // la ruta ya exige rol:admin
    }

    public function rules(): array
    {
        $creando = $this->route('ingrediente') === null;

        return [
            'nombre' => [
                'required', 'string', 'max:100',
                Rule::unique('ingredientes', 'nombre')
                    ->where('tenant_id', app(TenantManager::class)->id())
                    ->ignore($this->route('ingrediente')),
            ],
            // Rule::enum: solo acepta los valores del Enum (g, ml, u).
            'unidad' => $creando ? ['required', Rule::enum(UnidadMedida::class)] : ['prohibited'],
            'stock_minimo' => ['required', 'decimal:0,2', 'min:0', 'max:9999999'],
            'stock_inicial' => $creando ? ['nullable', 'decimal:0,2', 'min:0', 'max:9999999'] : ['prohibited'],
        ];
    }

    public function attributes(): array
    {
        return [
            'stock_minimo' => 'stock mínimo',
            'stock_inicial' => 'stock inicial',
        ];
    }
}
