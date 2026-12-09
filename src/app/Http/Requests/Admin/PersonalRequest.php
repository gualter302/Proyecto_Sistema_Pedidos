<?php

namespace App\Http\Requests\Admin;

use App\Enums\Rol;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Validación del formulario de empleados (RF-07).
 */
class PersonalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // la ruta ya exige rol:admin
    }

    public function rules(): array
    {
        $usuario = $this->route('usuario'); // null al crear
        $creando = $usuario === null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'lowercase', 'email', 'max:255',
                // OJO: aquí el único es GLOBAL (sin filtrar por tenant_id), a propósito.
                // El login busca por email en TODA la tabla users, así que dos personas
                // con el mismo correo en restaurantes distintos no podrían distinguirse.
                Rule::unique('users', 'email')->ignore($usuario),
            ],
            // Solo cocina o repartidor: un admin no puede crear otro admin ni "clientes" desde aquí.
            'rol' => ['required', Rule::enum(Rol::class)->only(Rol::personalGestionable())],
            // Clave obligatoria al crear; al editar, vacía = no cambiarla.
            'password' => [$creando ? 'required' : 'nullable', 'confirmed', Password::defaults()],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'nombre', 'email' => 'correo', 'rol' => 'rol', 'password' => 'contraseña'];
    }

    /** Datos listos para guardar: sin la clave si quedó vacía (el cast "hashed" la cifra). */
    public function datos(): array
    {
        return collect($this->validated())
            ->reject(fn ($valor, $campo) => $campo === 'password' && blank($valor))
            ->all();
    }
}
