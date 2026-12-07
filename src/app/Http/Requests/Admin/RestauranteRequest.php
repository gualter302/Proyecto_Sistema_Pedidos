<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Datos del restaurante que el admin puede cambiar (RF-08).
 *
 * El slug (subdominio) NO está aquí: cambiarlo rompería las URLs y las sesiones abiertas.
 * Tampoco "activo": suspender un restaurante sería tarea de un superadmin del SaaS.
 */
class RestauranteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'hora_apertura' => ['required', 'date_format:H:i'],
            // Simplificación: el restaurante abre y cierra el mismo día (no pasa de medianoche).
            'hora_cierre' => ['required', 'date_format:H:i', 'after:hora_apertura'],
            'costo_envio' => ['required', 'decimal:0,2', 'min:0', 'max:999.99'],
            'monto_minimo' => ['required', 'decimal:0,2', 'min:0', 'max:9999.99'],
        ];
    }

    public function attributes(): array
    {
        return [
            'telefono' => 'teléfono',
            'direccion' => 'dirección',
            'hora_apertura' => 'hora de apertura',
            'hora_cierre' => 'hora de cierre',
            'costo_envio' => 'costo de envío',
            'monto_minimo' => 'monto mínimo',
        ];
    }
}
