<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Ingrediente;
use App\Models\Producto;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Paso 2.5: menú público del restaurante (RF-15).
 */
class MenuPublicoTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $pizzeria;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pizzeria = Tenant::factory()->create(['slug' => 'pizzeria', 'hora_apertura' => '10:00', 'hora_cierre' => '22:00']);
    }

    private function producto(array $datos, ?Categoria $categoria = null): Producto
    {
        $categoria ??= Categoria::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $this->pizzeria->id, 'nombre' => 'Pizzas'], ['activo' => true, 'orden' => 1],
        );

        return Producto::factory()->create(array_merge(['tenant_id' => $this->pizzeria->id, 'categoria_id' => $categoria->id, 'disponible' => true], $datos));
    }

    public function test_se_ve_sin_iniciar_sesion_con_categorias_y_productos(): void
    {
        $this->producto(['nombre' => 'Pizza Margarita', 'precio' => 8.50]);

        $this->get('http://pizzeria.localhost/menu')
            ->assertOk()
            ->assertSee('Pizzas')
            ->assertSee('Pizza Margarita')
            ->assertSee('8.50');
    }

    public function test_no_muestra_productos_no_disponibles_ni_categorias_inactivas(): void
    {
        $this->producto(['nombre' => 'Visible']);
        $this->producto(['nombre' => 'Pausado', 'disponible' => false]);

        $inactiva = Categoria::factory()->create(['tenant_id' => $this->pizzeria->id, 'nombre' => 'Temporada', 'activo' => false]);
        $this->producto(['nombre' => 'De temporada'], $inactiva);

        $this->get('http://pizzeria.localhost/menu')
            ->assertSee('Visible')
            ->assertDontSee('Pausado')
            ->assertDontSee('De temporada')
            ->assertDontSee('Temporada');
    }

    public function test_muestra_porciones_segun_el_stock(): void
    {
        $masa = Ingrediente::factory()->create(['tenant_id' => $this->pizzeria->id, 'stock_actual' => 3, 'stock_reservado' => 0]);
        $brownie = Ingrediente::factory()->create(['tenant_id' => $this->pizzeria->id, 'stock_actual' => 0, 'stock_reservado' => 0]);

        $this->producto(['nombre' => 'Pizza'])->ingredientes()->attach($masa->id, ['cantidad' => 1]);
        $this->producto(['nombre' => 'Brownie'])->ingredientes()->attach($brownie->id, ['cantidad' => 1]);

        $this->get('http://pizzeria.localhost/menu')
            ->assertSee('¡Quedan 3!')
            ->assertSee('Agotado');
    }

    public function test_solo_muestra_el_menu_del_restaurante_del_subdominio(): void
    {
        $this->producto(['nombre' => 'Pizza Margarita']);

        $cevicheria = Tenant::factory()->create(['slug' => 'cevicheria']);
        $categoria = Categoria::factory()->create(['tenant_id' => $cevicheria->id, 'activo' => true]);
        Producto::factory()->create(['tenant_id' => $cevicheria->id, 'categoria_id' => $categoria->id, 'nombre' => 'Ceviche mixto', 'disponible' => true]);

        $this->get('http://cevicheria.localhost/menu')
            ->assertSee('Ceviche mixto')
            ->assertDontSee('Pizza Margarita');
    }

    public function test_en_el_dominio_central_no_hay_menu(): void
    {
        $this->get('http://localhost/menu')->assertNotFound();
    }

    public function test_indica_si_esta_abierto(): void
    {
        $this->assertTrue($this->pizzeria->estaAbierto(Carbon::parse('2026-12-06 10:00')));
        $this->assertTrue($this->pizzeria->estaAbierto(Carbon::parse('2026-12-06 21:59')));
        $this->assertFalse($this->pizzeria->estaAbierto(Carbon::parse('2026-12-06 22:00')));
        $this->assertFalse($this->pizzeria->estaAbierto(Carbon::parse('2026-12-06 09:30')));

        Carbon::setTestNow('2026-12-06 23:00');
        $this->get('http://pizzeria.localhost/menu')->assertSee('Cerrado');
        Carbon::setTestNow();
    }
}
