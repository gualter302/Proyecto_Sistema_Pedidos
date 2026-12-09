<?php

namespace App\Http\Requests\Admin;

use App\Tenancy\TenantManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación del formulario de productos, incluida su receta.
 *
 * La receta llega como un arreglo de filas:
 *   receta[0][ingrediente_id] = 3   receta[0][cantidad] = 200
 *   receta[1][ingrediente_id] = 5   receta[1][cantidad] = 1
 * y se valida fila por fila con la notación "receta.*.campo".
 */
class ProductoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // la ruta ya exige rol:admin
    }

    public function rules(): array
    {
        $tenantId = app(TenantManager::class)->id();

        return [
            // exists + where tenant_id: la categoría debe existir Y ser de este restaurante.
            // Sin el where, alguien podría enviar el id de una categoría de otro restaurante.
            'categoria_id' => ['required', 'integer', Rule::exists('categorias', 'id')->where('tenant_id', $tenantId)],
            'nombre' => [
                'required', 'string', 'max:120',
                Rule::unique('productos', 'nombre')->where('tenant_id', $tenantId)->ignore($this->route('producto')),
            ],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'precio' => ['required', 'decimal:0,2', 'min:0.01', 'max:9999.99'],
            'imagen' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'], // KB -> 2 MB
            'quitar_imagen' => ['boolean'],
            'disponible' => ['boolean'],

            'receta' => ['array'],
            'receta.*.ingrediente_id' => [
                'required', 'integer', 'distinct',  // distinct: el mismo ingrediente no puede ir dos veces
                Rule::exists('ingredientes', 'id')->where('tenant_id', $tenantId),
            ],
            'receta.*.cantidad' => ['required', 'decimal:0,2', 'min:0.01', 'max:99999'],
        ];
    }

    public function attributes(): array
    {
        return [
            'categoria_id' => 'categoría',
            'descripcion' => 'descripción',
            'receta.*.ingrediente_id' => 'ingrediente',
            'receta.*.cantidad' => 'cantidad',
        ];
    }

    protected function prepareForValidation(): void
    {
        // Las filas vacías del formulario (sin ingrediente elegido) se descartan.
        $receta = collect($this->input('receta', []))
            ->filter(fn ($fila) => filled($fila['ingrediente_id'] ?? null))
            ->values()
            ->all();

        $this->merge([
            'receta' => $receta,
            'disponible' => $this->boolean('disponible'),
            'quitar_imagen' => $this->boolean('quitar_imagen'),
        ]);
    }
}
