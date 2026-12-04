<?php

namespace Database\Factories;

use App\Enums\UnidadMedida;
use App\Models\Ingrediente;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ingrediente>
 */
class IngredienteFactory extends Factory
{
    protected $model = Ingrediente::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'nombre' => fake()->unique()->word(),
            'unidad' => fake()->randomElement(UnidadMedida::cases()),
            'stock_actual' => 1000,
            'stock_reservado' => 0,
            'stock_minimo' => 100,
        ];
    }
}
