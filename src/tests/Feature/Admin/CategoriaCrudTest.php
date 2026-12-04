<?php

namespace Tests\Feature\Admin;

use App\Enums\Rol;
use App\Models\Categoria;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Paso 2.2: CRUD de categorías (RF-09).
 */
class CategoriaCrudTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $pizzeria;

    private Tenant $cevicheria;

    private User $admin;

    private string $url = 'http://pizzeria.localhost/admin/categorias';

    protected function setUp(): void
    {
        parent::setUp();

        $this->pizzeria = Tenant::factory()->create(['slug' => 'pizzeria']);
        $this->cevicheria = Tenant::factory()->create(['slug' => 'cevicheria']);
        $this->admin = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Admin)->create();
    }

    // ---------- Acceso ----------

    public function test_invitado_es_enviado_al_login(): void
    {
        $this->get($this->url)->assertRedirect('/login');
    }

    public function test_solo_el_admin_puede_entrar(): void
    {
        foreach ([Rol::Cocina, Rol::Repartidor, Rol::Cliente] as $rol) {
            $usuario = User::factory()->deRestaurante($this->pizzeria)->conRol($rol)->create();
            $this->actingAs($usuario)->get($this->url)->assertForbidden();
        }

        $this->actingAs($this->admin)->get($this->url)->assertOk();
    }

    // ---------- Listado ----------

    public function test_listado_muestra_solo_categorias_del_restaurante(): void
    {
        Categoria::factory()->create(['tenant_id' => $this->pizzeria->id, 'nombre' => 'Pizzas']);
        Categoria::factory()->create(['tenant_id' => $this->cevicheria->id, 'nombre' => 'Ceviches']);

        $this->actingAs($this->admin)->get($this->url)
            ->assertOk()
            ->assertSee('Pizzas')
            ->assertDontSee('Ceviches');
    }

    // ---------- Crear ----------

    public function test_admin_crea_una_categoria(): void
    {
        $this->actingAs($this->admin)->post($this->url, [
            'nombre' => 'Postres',
            'descripcion' => 'Dulces',
            'orden' => 3,
            'activo' => '1',
        ])->assertRedirect('/admin/categorias')->assertSessionHas('status');

        $this->assertDatabaseHas('categorias', [
            'tenant_id' => $this->pizzeria->id,   // asignado por BelongsToTenant
            'nombre' => 'Postres',
            'orden' => 3,
            'activo' => true,
        ]);
    }

    public function test_checkbox_desmarcado_guarda_inactiva(): void
    {
        $this->actingAs($this->admin)->post($this->url, ['nombre' => 'Oculta', 'orden' => 0]);

        $this->assertDatabaseHas('categorias', ['nombre' => 'Oculta', 'activo' => false]);
    }

    public function test_no_se_puede_inyectar_otro_tenant_id(): void
    {
        $this->actingAs($this->admin)->post($this->url, [
            'nombre' => 'Intrusa',
            'orden' => 0,
            'tenant_id' => $this->cevicheria->id,   // campo extra malicioso
        ]);

        $this->assertDatabaseHas('categorias', ['nombre' => 'Intrusa', 'tenant_id' => $this->pizzeria->id]);
    }

    public function test_validacion_de_campos_obligatorios(): void
    {
        $this->actingAs($this->admin)->post($this->url, ['nombre' => '', 'orden' => -1])
            ->assertSessionHasErrors(['nombre', 'orden']);

        $this->assertDatabaseCount('categorias', 0);
    }

    public function test_nombre_unico_dentro_del_restaurante(): void
    {
        Categoria::factory()->create(['tenant_id' => $this->pizzeria->id, 'nombre' => 'Bebidas']);

        $this->actingAs($this->admin)->post($this->url, ['nombre' => 'Bebidas', 'orden' => 0])
            ->assertSessionHasErrors('nombre');
    }

    public function test_nombre_repetido_en_otro_restaurante_esta_permitido(): void
    {
        Categoria::factory()->create(['tenant_id' => $this->cevicheria->id, 'nombre' => 'Bebidas']);

        $this->actingAs($this->admin)->post($this->url, ['nombre' => 'Bebidas', 'orden' => 0])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('categorias', ['nombre' => 'Bebidas', 'tenant_id' => $this->pizzeria->id]);
    }

    // ---------- Editar ----------

    public function test_admin_edita_una_categoria_y_puede_conservar_su_nombre(): void
    {
        $categoria = Categoria::factory()->create(['tenant_id' => $this->pizzeria->id, 'nombre' => 'Pizzas', 'orden' => 1]);

        $this->actingAs($this->admin)->get("{$this->url}/{$categoria->id}/edit")->assertOk()->assertSee('Pizzas');

        // Mismo nombre + otro orden: el unique ignora a la propia categoría.
        $this->actingAs($this->admin)->put("{$this->url}/{$categoria->id}", ['nombre' => 'Pizzas', 'orden' => 5, 'activo' => '1'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/categorias');

        $this->assertSame(5, $categoria->fresh()->orden);
    }

    public function test_no_se_puede_editar_categoria_de_otro_restaurante(): void
    {
        $ajena = Categoria::factory()->create(['tenant_id' => $this->cevicheria->id, 'nombre' => 'Ceviches']);

        $this->actingAs($this->admin)->get("{$this->url}/{$ajena->id}/edit")->assertNotFound();
        $this->actingAs($this->admin)->put("{$this->url}/{$ajena->id}", ['nombre' => 'Hackeada', 'orden' => 0])->assertNotFound();

        $this->assertSame('Ceviches', $ajena->fresh()->nombre);
    }

    // ---------- Eliminar ----------

    public function test_admin_elimina_categoria_vacia(): void
    {
        $categoria = Categoria::factory()->create(['tenant_id' => $this->pizzeria->id]);

        $this->actingAs($this->admin)->delete("{$this->url}/{$categoria->id}")->assertRedirect('/admin/categorias');

        $this->assertModelMissing($categoria);
    }

    public function test_no_se_elimina_categoria_con_productos(): void
    {
        $producto = Producto::factory()->create(['tenant_id' => $this->pizzeria->id]);

        $this->actingAs($this->admin)
            ->from($this->url)
            ->delete("{$this->url}/{$producto->categoria_id}")
            ->assertRedirect($this->url)
            ->assertSessionHas('error');

        $this->assertModelExists($producto->categoria);
    }

    public function test_no_se_puede_eliminar_categoria_de_otro_restaurante(): void
    {
        $ajena = Categoria::factory()->create(['tenant_id' => $this->cevicheria->id]);

        $this->actingAs($this->admin)->delete("{$this->url}/{$ajena->id}")->assertNotFound();

        $this->assertModelExists($ajena);
    }
}
