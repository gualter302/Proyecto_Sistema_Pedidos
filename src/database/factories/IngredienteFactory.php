<?php

namespace Database\Factories;

use App\Enums\UnidadMedida;
use App\Models\Ingrediente;
use App\Models\Tenant;
use App\Tenancy\TenantManager;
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
            // Restaurante activo en el TenantManager (si hay uno); si no, crea un restaurante nuevo.
            'tenant_id' => fn () => app(TenantManager::class)->id() ?? Tenant::factory(),
            'nombre' => fake()->unique()->word(),
            'unidad' => fake()->randomElement(UnidadMedida::cases()),
            'stock_actual' => 1000,
            'stock_reservado' => 0,
            'stock_minimo' => 100,
        ];
    }
}
