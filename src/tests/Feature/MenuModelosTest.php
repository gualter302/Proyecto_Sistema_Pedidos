<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Ingrediente;
use App\Models\Producto;
use App\Models\Tenant;
use App\Tenancy\TenantManager;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Paso 2.1: modelos del menú e inventario, sus relaciones y el aislamiento por restaurante.
 */
class MenuModelosTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $pizzeria;

    private Tenant $cevicheria;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pizzeria = Tenant::factory()->create(['slug' => 'pizzeria']);
        $this->cevicheria = Tenant::factory()->create(['slug' => 'cevicheria']);
    }

    private function enRestaurante(Tenant $tenant): void
    {
        app(TenantManager::class)->setTenant($tenant);
    }

    public function test_se_asigna_tenant_id_automaticamente(): void
    {
        $this->enRestaurante($this->pizzeria);

        $categoria = Categoria::create(['nombre' => 'Pizzas']);
        $ingrediente = Ingrediente::create(['nombre' => 'Queso', 'unidad' => 'g']);

        $this->assertSame($this->pizzeria->id, $categoria->tenant_id);
        $this->assertSame($this->pizzeria->id, $ingrediente->tenant_id);
    }

    public function test_cada_restaurante_ve_solo_su_menu(): void
    {
        Producto::factory()->count(3)->create(['tenant_id' => $this->pizzeria->id]);
        Producto::factory()->count(2)->create(['tenant_id' => $this->cevicheria->id]);
        Ingrediente::factory()->count(4)->create(['tenant_id' => $this->cevicheria->id]);

        $this->enRestaurante($this->pizzeria);
        $this->assertSame(3, Producto::count());
        $this->assertSame(0, Ingrediente::count());

        $this->enRestaurante($this->cevicheria);
        $this->assertSame(2, Producto::count());
        $this->assertSame(4, Ingrediente::count());
    }

    public function test_mismo_nombre_permitido_en_distintos_restaurantes_pero_no_en_el_mismo(): void
    {
        Categoria::factory()->create(['tenant_id' => $this->pizzeria->id, 'nombre' => 'Bebidas']);
        Categoria::factory()->create(['tenant_id' => $this->cevicheria->id, 'nombre' => 'Bebidas']);

        $this->expectException(QueryException::class); // índice único (tenant_id, nombre)
        Categoria::factory()->create(['tenant_id' => $this->pizzeria->id, 'nombre' => 'Bebidas']);
    }

    public function test_relaciones_categoria_producto_y_receta(): void
    {
        $this->enRestaurante($this->pizzeria);

        $categoria = Categoria::create(['nombre' => 'Pizzas']);
        $producto = $categoria->productos()->create(['nombre' => 'Margarita', 'precio' => 8.5]);
        $masa = Ingrediente::create(['nombre' => 'Masa', 'unidad' => 'u', 'stock_actual' => 10]);
        $queso = Ingrediente::create(['nombre' => 'Queso', 'unidad' => 'g', 'stock_actual' => 1000]);

        $producto->ingredientes()->attach([
            $masa->id => ['cantidad' => 1],
            $queso->id => ['cantidad' => 200],
        ]);

        $this->assertTrue($producto->categoria->is($categoria));
        $this->assertCount(2, $producto->ingredientes);
        $this->assertEquals(200, $producto->ingredientes->firstWhere('nombre', 'Queso')->pivot->cantidad);
        $this->assertTrue($queso->productos->first()->is($producto)); // relación inversa
        $this->assertSame('8.50', $producto->precio);                  // decimal exacto, como texto
    }

    public function test_porciones_disponibles_usa_el_ingrediente_mas_escaso(): void
    {
        $this->enRestaurante($this->pizzeria);

        $producto = Producto::factory()->create(['tenant_id' => $this->pizzeria->id]);
        $masa = Ingrediente::create(['nombre' => 'Masa', 'unidad' => 'u', 'stock_actual' => 3]);
        $queso = Ingrediente::create(['nombre' => 'Queso', 'unidad' => 'g', 'stock_actual' => 1000, 'stock_reservado' => 200]);

        $producto->ingredientes()->attach([$masa->id => ['cantidad' => 1], $queso->id => ['cantidad' => 200]]);

        // Masa: 3 / 1 = 3.  Queso: (1000 - 200) / 200 = 4.  El mínimo es 3.
        $this->assertSame(3, $producto->porcionesDisponibles());
    }

    public function test_producto_sin_receta_no_tiene_limite_de_stock(): void
    {
        $producto = Producto::factory()->create(['tenant_id' => $this->pizzeria->id]);

        $this->assertNull($producto->porcionesDisponibles());
    }

    public function test_scope_bajo_stock_considera_lo_reservado(): void
    {
        $this->enRestaurante($this->pizzeria);

        Ingrediente::create(['nombre' => 'Suficiente', 'unidad' => 'g', 'stock_actual' => 500, 'stock_minimo' => 100]);
        Ingrediente::create(['nombre' => 'Escaso', 'unidad' => 'g', 'stock_actual' => 50, 'stock_minimo' => 100]);
        // Hay 500 pero 450 están reservados: disponibles 50 <= 100 -> bajo stock.
        Ingrediente::create(['nombre' => 'Comprometido', 'unidad' => 'g', 'stock_actual' => 500, 'stock_reservado' => 450, 'stock_minimo' => 100]);

        $this->assertEqualsCanonicalizing(['Escaso', 'Comprometido'], Ingrediente::bajoStock()->pluck('nombre')->all());
    }

    public function test_no_se_puede_borrar_una_categoria_con_productos(): void
    {
        $producto = Producto::factory()->create(['tenant_id' => $this->pizzeria->id]);

        $this->expectException(QueryException::class); // FK restrictOnDelete
        $producto->categoria->delete();
    }

    public function test_seeder_del_menu_es_idempotente(): void
    {
        $this->seed(); // DatabaseSeeder: restaurantes, usuarios y menú
        $this->seed(); // segunda vez: no debe duplicar

        $this->enRestaurante(Tenant::where('slug', 'pizzeria')->first());
        $this->assertSame(6, Producto::count());
        $this->assertSame(3, Producto::firstWhere('nombre', 'Pizza Margarita')->ingredientes()->count());
    }
}
