<?php

namespace App\Http\Requests\Admin;

use App\Tenancy\TenantManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación del formulario de categorías (crear y editar).
 *
 * Un Form Request saca la validación del controlador: Laravel lo ejecuta
 * ANTES de entrar al método. Si algo falla, regresa al formulario con los
 * errores y los datos escritos (old()), sin que el controlador haga nada.
 */
class CategoriaRequest extends FormRequest
{
    /**
     * ¿Puede este usuario enviar el formulario?
     * La ruta ya exige rol:admin, así que aquí basta con true.
     */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // En "editar" la ruta trae la categoría; en "crear" es null.
        $categoria = $this->route('categoria');

        return [
            'nombre' => [
                'required', 'string', 'max:100',
                // Único dentro de ESTE restaurante. La regla "unique" consulta la tabla
                // directamente (sin Eloquent), así que el global scope NO aplica:
                // hay que agregar el filtro por tenant_id a mano.
                Rule::unique('categorias', 'nombre')
                    ->where('tenant_id', app(TenantManager::class)->id())
                    ->ignore($categoria),   // al editar, no chocar consigo misma
            ],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'orden' => ['required', 'integer', 'min:0', 'max:999'],
            'activo' => ['boolean'],
        ];
    }

    /** Nombres legibles de los campos para los mensajes de error. */
    public function attributes(): array
    {
        return [
            'nombre' => 'nombre',
            'descripcion' => 'descripción',
            'orden' => 'orden',
        ];
    }

    /**
     * Un checkbox desmarcado NO se envía en el formulario. Antes de validar
     * lo convertimos en true/false para que "activo" siempre tenga valor.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['activo' => $this->boolean('activo')]);
    }
}
