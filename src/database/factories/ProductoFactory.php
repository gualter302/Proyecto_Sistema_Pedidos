<?php

namespace Database\Factories;

use App\Models\Categoria;
use App\Models\Producto;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Producto>
 */
class ProductoFactory extends Factory
{
    protected $model = Producto::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            // La categoría se crea en el MISMO restaurante que el producto.
            // $atributos ya trae el tenant_id resuelto de la línea anterior.
            'categoria_id' => fn (array $atributos) => Categoria::factory()->create(['tenant_id' => $atributos['tenant_id']])->id,
            'nombre' => fake()->unique()->words(2, true),
            'precio' => fake()->randomFloat(2, 1, 15),
            'disponible' => true,
        ];
    }
}
