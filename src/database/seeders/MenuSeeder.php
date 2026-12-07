<?php

namespace Database\Seeders;

use App\Enums\UnidadMedida;
use App\Models\Categoria;
use App\Models\Ingrediente;
use App\Models\Producto;
use App\Models\Tenant;
use App\Services\InventarioService;
use App\Tenancy\TenantManager;
use Illuminate\Database\Seeder;

/**
 * Menú de prueba de cada restaurante: categorías, ingredientes, productos y recetas.
 *
 * Truco: fijamos el restaurante en el TenantManager antes de crear sus datos.
 * Así BelongsToTenant asigna tenant_id solo y las búsquedas (updateOrCreate)
 * quedan filtradas por ese restaurante, igual que en un request real.
 */
class MenuSeeder extends Seeder
{
    public function run(): void
    {
        $tenancy = app(TenantManager::class);
        $inventario = app(InventarioService::class);

        foreach ($this->menus() as $slug => $menu) {
            $tenant = Tenant::where('slug', $slug)->first();
            if (! $tenant) {
                continue;
            }

            $tenancy->setTenant($tenant);

            // 1. Ingredientes: [nombre => [unidad, stock_actual, stock_minimo]]
            $ingredientes = [];
            //    El stock inicial entra por InventarioService (como una "entrada"), así el
            //    historial de movimientos explica de dónde salió. Solo la primera vez.
            foreach ($menu['ingredientes'] as $nombre => [$unidad, $stock, $minimo]) {
                $ingrediente = Ingrediente::firstOrCreate(
                    ['nombre' => $nombre],
                    ['unidad' => $unidad, 'stock_minimo' => $minimo],
                );

                if ($ingrediente->wasRecentlyCreated) {
                    $inventario->registrarEntrada($ingrediente, $stock, null, 'Stock inicial (datos de prueba)');
                }

                $ingredientes[$nombre] = $ingrediente;
            }

            // 2. Categorías con sus productos y la receta de cada uno.
            foreach ($menu['categorias'] as $orden => [$nombreCategoria, $productos]) {
                $categoria = Categoria::updateOrCreate(['nombre' => $nombreCategoria], ['orden' => $orden]);

                foreach ($productos as [$nombreProducto, $precio, $descripcion, $receta]) {
                    $producto = Producto::updateOrCreate(
                        ['nombre' => $nombreProducto],
                        ['categoria_id' => $categoria->id, 'precio' => $precio, 'descripcion' => $descripcion],
                    );

                    // sync() deja la receta EXACTAMENTE así: agrega, actualiza y quita lo que sobre.
                    // Formato: [id_ingrediente => ['cantidad' => x], ...]
                    $producto->ingredientes()->sync(
                        collect($receta)->mapWithKeys(fn ($cantidad, $ingrediente) => [
                            $ingredientes[$ingrediente]->id => ['cantidad' => $cantidad],
                        ])
                    );
                }
            }
        }

        $tenancy->setTenant(null);
    }

    private function menus(): array
    {
        $g = UnidadMedida::Gramo;
        $ml = UnidadMedida::Mililitro;
        $u = UnidadMedida::Unidad;

        return [
            'pizzeria' => [
                'ingredientes' => [
                    'Masa de pizza' => [$u, 40, 10],
                    'Salsa de tomate' => [$ml, 5000, 1000],
                    'Queso mozzarella' => [$g, 8000, 2000],
                    'Pepperoni' => [$g, 3000, 500],
                    'Jamón' => [$g, 3000, 500],
                    'Piña' => [$g, 2000, 400],
                    'Gaseosa 500 ml' => [$u, 48, 12],
                    'Agua 500 ml' => [$u, 36, 12],
                    'Brownie' => [$u, 4, 5],          // bajo stock a propósito (para probar alertas)
                ],
                'categorias' => [
                    ['Pizzas', [
                        ['Pizza Margarita', 8.50, 'Salsa de tomate y mozzarella.', ['Masa de pizza' => 1, 'Salsa de tomate' => 120, 'Queso mozzarella' => 200]],
                        ['Pizza Pepperoni', 9.90, 'Mozzarella y pepperoni.', ['Masa de pizza' => 1, 'Salsa de tomate' => 120, 'Queso mozzarella' => 180, 'Pepperoni' => 100]],
                        ['Pizza Hawaiana', 9.50, 'Jamón y piña.', ['Masa de pizza' => 1, 'Salsa de tomate' => 120, 'Queso mozzarella' => 180, 'Jamón' => 100, 'Piña' => 80]],
                    ]],
                    ['Bebidas', [
                        ['Gaseosa', 1.25, 'Botella de 500 ml.', ['Gaseosa 500 ml' => 1]],
                        ['Agua', 0.90, 'Botella de 500 ml.', ['Agua 500 ml' => 1]],
                    ]],
                    ['Postres', [
                        ['Brownie', 2.50, 'Brownie de chocolate.', ['Brownie' => 1]],
                    ]],
                ],
            ],
            'cevicheria' => [
                'ingredientes' => [
                    'Camarón' => [$g, 6000, 1500],
                    'Pescado' => [$g, 5000, 1500],
                    'Limón' => [$u, 300, 60],
                    'Cebolla' => [$g, 4000, 800],
                    'Tomate' => [$g, 3000, 600],
                    'Chifles (porción)' => [$u, 60, 15],
                    'Agua 500 ml' => [$u, 24, 12],
                ],
                'categorias' => [
                    ['Ceviches', [
                        ['Ceviche de camarón', 7.50, 'Con chifles.', ['Camarón' => 250, 'Limón' => 4, 'Cebolla' => 50, 'Tomate' => 60, 'Chifles (porción)' => 1]],
                        ['Ceviche de pescado', 6.50, 'Con chifles.', ['Pescado' => 250, 'Limón' => 4, 'Cebolla' => 50, 'Chifles (porción)' => 1]],
                        ['Ceviche mixto', 8.50, 'Camarón y pescado, con chifles.', ['Camarón' => 130, 'Pescado' => 130, 'Limón' => 5, 'Cebolla' => 50, 'Tomate' => 50, 'Chifles (porción)' => 1]],
                    ]],
                    ['Bebidas', [
                        ['Agua', 0.90, 'Botella de 500 ml.', ['Agua 500 ml' => 1]],
                        ['Limonada', 1.50, 'Natural, vaso de 400 ml.', ['Limón' => 3]],
                    ]],
                ],
            ],
        ];
    }
}
