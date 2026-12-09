<?php

namespace Database\Factories;

use App\Models\Categoria;
use App\Models\Tenant;
use App\Tenancy\TenantManager;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Categoria>
 */
class CategoriaFactory extends Factory
{
    protected $model = Categoria::class;

    public function definition(): array
    {
        return [
            // Restaurante activo en el TenantManager (si hay uno); si no, crea un restaurante nuevo.
            'tenant_id' => fn () => app(TenantManager::class)->id() ?? Tenant::factory(),
            'nombre' => fake()->unique()->word(),
            'orden' => fake()->numberBetween(0, 10),
            'activo' => true,
        ];
    }
}
