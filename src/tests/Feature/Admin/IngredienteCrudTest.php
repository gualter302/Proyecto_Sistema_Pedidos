<?php

namespace Tests\Feature\Admin;

use App\Enums\Rol;
use App\Enums\TipoMovimiento;
use App\Models\Ingrediente;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Paso 2.4: pantallas de inventario (RF-11, RF-13, RF-14).
 */
class IngredienteCrudTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $pizzeria;

    private Tenant $cevicheria;

    private User $admin;

    private string $url = 'http://pizzeria.localhost/admin/ingredientes';

    protected function setUp(): void
    {
        parent::setUp();

        $this->pizzeria = Tenant::factory()->create(['slug' => 'pizzeria']);
        $this->cevicheria = Tenant::factory()->create(['slug' => 'cevicheria']);
        $this->admin = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Admin)->create();
    }

    private function ingrediente(array $datos = []): Ingrediente
    {
        return Ingrediente::factory()->create(array_merge(['tenant_id' => $this->pizzeria->id, 'unidad' => 'g'], $datos));
    }

    public function test_solo_el_admin_puede_entrar(): void
    {
        $cocina = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Cocina)->create();

        $this->actingAs($cocina)->get($this->url)->assertForbidden();
        $this->actingAs($this->admin)->get($this->url)->assertOk();
    }

    public function test_crear_con_stock_inicial_registra_una_entrada(): void
    {
        $this->actingAs($this->admin)->post($this->url, [
            'nombre' => 'Queso', 'unidad' => 'g', 'stock_minimo' => '500', 'stock_inicial' => '8000',
        ])->assertSessionHasNoErrors();

        $queso = Ingrediente::withoutGlobalScopes()->firstWhere('nombre', 'Queso');

        $this->assertSame($this->pizzeria->id, $queso->tenant_id);
        $this->assertEquals(8000, $queso->stock_actual);
        $this->assertSame(TipoMovimiento::Entrada, $queso->movimientos()->first()->tipo);
    }

    public function test_unidad_invalida_es_rechazada(): void
    {
        $this->actingAs($this->admin)->post($this->url, ['nombre' => 'X', 'unidad' => 'kg', 'stock_minimo' => 0])
            ->assertSessionHasErrors('unidad');
    }

    public function test_editar_no_permite_cambiar_unidad_ni_stock(): void
    {
        $queso = $this->ingrediente(['nombre' => 'Queso', 'stock_actual' => 100]);

        // Enviar unidad o stock_inicial al editar está prohibido.
        $this->actingAs($this->admin)->put("{$this->url}/{$queso->id}", ['nombre' => 'Queso', 'stock_minimo' => 10, 'unidad' => 'ml'])
            ->assertSessionHasErrors('unidad');

        // stock_actual no está en la validación: aunque se envíe, se ignora.
        $this->actingAs($this->admin)->put("{$this->url}/{$queso->id}", ['nombre' => 'Queso mozzarella', 'stock_minimo' => 10, 'stock_actual' => 99999])
            ->assertSessionHasNoErrors();

        $queso->refresh();
        $this->assertSame('Queso mozzarella', $queso->nombre);
        $this->assertEquals(100, $queso->stock_actual);
    }

    public function test_registrar_entrada_desde_la_pantalla(): void
    {
        $queso = $this->ingrediente(['stock_actual' => 100]);

        $this->actingAs($this->admin)->post("{$this->url}/{$queso->id}/movimientos", ['tipo' => 'entrada', 'cantidad' => '250', 'nota' => 'Factura 12'])
            ->assertRedirect("/admin/ingredientes/{$queso->id}")
            ->assertSessionHas('status');

        $this->assertEquals(350, $queso->fresh()->stock_actual);

        $this->actingAs($this->admin)->get("{$this->url}/{$queso->id}")->assertOk()->assertSee('Factura 12');
    }

    public function test_ajuste_exige_motivo_y_respeta_lo_reservado(): void
    {
        $queso = $this->ingrediente(['stock_actual' => 1000, 'stock_reservado' => 300]);

        $this->actingAs($this->admin)->post("{$this->url}/{$queso->id}/movimientos", ['tipo' => 'ajuste', 'cantidad' => '900'])
            ->assertSessionHasErrors('nota');

        $this->actingAs($this->admin)->post("{$this->url}/{$queso->id}/movimientos", ['tipo' => 'ajuste', 'cantidad' => '100', 'nota' => 'Conteo'])
            ->assertSessionHasErrors('cantidad'); // quedaría debajo de lo reservado

        $this->assertEquals(1000, $queso->fresh()->stock_actual);
    }

    public function test_filtro_bajo_stock(): void
    {
        $this->ingrediente(['nombre' => 'Abundante', 'stock_actual' => 1000, 'stock_minimo' => 100]);
        $this->ingrediente(['nombre' => 'Escaso', 'stock_actual' => 50, 'stock_minimo' => 100]);

        $this->actingAs($this->admin)->get("{$this->url}?bajo_stock=1")
            ->assertSee('Escaso')->assertDontSee('Abundante');
    }

    public function test_dashboard_avisa_ingredientes_bajo_stock(): void
    {
        $this->ingrediente(['nombre' => 'Escaso', 'stock_actual' => 50, 'stock_minimo' => 100]);

        $this->actingAs($this->admin)->get('http://pizzeria.localhost/dashboard')
            ->assertSee('necesita reabastecerse')->assertSee('Escaso');
    }

    public function test_no_se_elimina_ingrediente_usado_en_recetas(): void
    {
        $queso = $this->ingrediente();
        $producto = Producto::factory()->create(['tenant_id' => $this->pizzeria->id]);
        $producto->ingredientes()->attach($queso->id, ['cantidad' => 100]);

        $this->actingAs($this->admin)->from("{$this->url}/{$queso->id}/edit")->delete("{$this->url}/{$queso->id}")
            ->assertSessionHas('error');
        $this->assertModelExists($queso);

        $libre = $this->ingrediente(['nombre' => 'Libre']);
        $this->actingAs($this->admin)->delete("{$this->url}/{$libre->id}")->assertRedirect('/admin/ingredientes');
        $this->assertModelMissing($libre);
    }

    public function test_ingredientes_de_otro_restaurante_dan_404(): void
    {
        $ajeno = Ingrediente::factory()->create(['tenant_id' => $this->cevicheria->id, 'stock_actual' => 10]);

        $this->actingAs($this->admin)->get("{$this->url}/{$ajeno->id}")->assertNotFound();
        $this->actingAs($this->admin)->post("{$this->url}/{$ajeno->id}/movimientos", ['tipo' => 'entrada', 'cantidad' => '5'])->assertNotFound();

        $this->assertEquals(10, $ajeno->fresh()->stock_actual);
    }
}
