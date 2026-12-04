<?php

namespace Database\Factories;

use App\Models\Categoria;
use App\Models\Tenant;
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
            'tenant_id' => Tenant::factory(),   // si no se indica, crea un restaurante nuevo
            'nombre' => fake()->unique()->word(),
            'orden' => fake()->numberBetween(0, 10),
            'activo' => true,
        ];
    }
}
