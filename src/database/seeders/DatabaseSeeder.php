<?php

namespace Database\Seeders;

use App\Enums\Rol;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Datos de prueba: 2 restaurantes con un usuario por rol cada uno.
 * Contraseña de todos: "password".
 *
 * Es IDEMPOTENTE (firstOrCreate / updateOrCreate): se puede correr varias
 * veces sin duplicar datos.
 */
class DatabaseSeeder extends Seeder
{
    // Nota: NO usamos WithoutModelEvents (como en el demo): los eventos "creating"
    // forman parte de cómo se asigna tenant_id.

    public function run(): void
    {
        $restaurantes = [
            ['slug' => 'pizzeria', 'nombre' => 'Pizzería La Esquina', 'hora_apertura' => '11:00', 'hora_cierre' => '23:00', 'costo_envio' => 1.50, 'monto_minimo' => 6.00],
            ['slug' => 'cevicheria', 'nombre' => 'Cevichería El Puerto', 'hora_apertura' => '08:00', 'hora_cierre' => '17:00', 'costo_envio' => 2.00, 'monto_minimo' => 8.00],
        ];

        foreach ($restaurantes as $datos) {
            $tenant = Tenant::updateOrCreate(['slug' => $datos['slug']], $datos);

            foreach (Rol::cases() as $rol) {
                User::updateOrCreate(
                    ['email' => "{$rol->value}@{$tenant->slug}.test"],   // ej: cocina@pizzeria.test
                    [
                        'name' => "{$rol->etiqueta()} ({$tenant->nombre})",
                        'password' => Hash::make('password'),
                        'tenant_id' => $tenant->id,
                        'rol' => $rol,
                        'email_verified_at' => now(),
                    ],
                );
            }
        }

        $this->call([MenuSeeder::class, PedidosDemoSeeder::class]);
    }
}
