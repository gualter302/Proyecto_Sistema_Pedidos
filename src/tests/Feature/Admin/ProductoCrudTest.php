<?php

namespace Tests\Feature\Admin;

use App\Enums\Rol;
use App\Models\Categoria;
use App\Models\Ingrediente;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ProductoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Paso 2.3: CRUD de productos con receta e imagen (RF-10, RF-12).
 */
class ProductoCrudTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $pizzeria;

    private Tenant $cevicheria;

    private User $admin;

    private Categoria $pizzas;

    private Ingrediente $masa;

    private Ingrediente $queso;

    private string $url = 'http://pizzeria.localhost/admin/productos';

    protected function setUp(): void
    {
        parent::setUp();

        // Disco falso: los archivos "subidos" no tocan el disco real.
        Storage::fake(ProductoService::DISCO);

        $this->pizzeria = Tenant::factory()->create(['slug' => 'pizzeria']);
        $this->cevicheria = Tenant::factory()->create(['slug' => 'cevicheria']);
        $this->admin = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Admin)->create();

        $this->pizzas = Categoria::factory()->create(['tenant_id' => $this->pizzeria->id, 'nombre' => 'Pizzas']);
        $this->masa = Ingrediente::factory()->create(['tenant_id' => $this->pizzeria->id, 'nombre' => 'Masa', 'unidad' => 'u']);
        $this->queso = Ingrediente::factory()->create(['tenant_id' => $this->pizzeria->id, 'nombre' => 'Queso', 'unidad' => 'g']);
    }

    /**
     * Imagen PNG real de 1x1 píxel. UploadedFile::fake()->image() necesitaría la
     * extensión GD de PHP para dibujarla; con los bytes de un PNG no hace falta.
     */
    private function imagenPng(string $nombre): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($nombre, $png);
    }

    private function datosValidos(array $cambios = []): array
    {
        return array_merge([
            'categoria_id' => $this->pizzas->id,
            'nombre' => 'Pizza Margarita',
            'descripcion' => 'Clásica',
            'precio' => '8.50',
            'disponible' => '1',
            'receta' => [
                ['ingrediente_id' => $this->masa->id, 'cantidad' => '1'],
                ['ingrediente_id' => $this->queso->id, 'cantidad' => '200'],
            ],
        ], $cambios);
    }

    public function test_solo_el_admin_puede_entrar(): void
    {
        $cocina = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Cocina)->create();

        $this->actingAs($cocina)->get($this->url)->assertForbidden();
        $this->actingAs($this->admin)->get($this->url)->assertOk();
        $this->actingAs($this->admin)->get("{$this->url}/create")->assertOk()->assertSee('Queso');
    }

    public function test_admin_crea_producto_con_receta(): void
    {
        $this->actingAs($this->admin)->post($this->url, $this->datosValidos())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/productos');

        $producto = Producto::withoutGlobalScopes()->firstWhere('nombre', 'Pizza Margarita');

        $this->assertSame($this->pizzeria->id, $producto->tenant_id);
        $this->assertSame('8.50', $producto->precio);
        $this->assertEquals(200, $producto->ingredientes()->find($this->queso->id)->pivot->cantidad);
        $this->assertCount(2, $producto->ingredientes);
    }

    public function test_filas_vacias_de_receta_se_ignoran(): void
    {
        $datos = $this->datosValidos();
        $datos['receta'][] = ['ingrediente_id' => '', 'cantidad' => ''];

        $this->actingAs($this->admin)->post($this->url, $datos)->assertSessionHasNoErrors();

        $this->assertCount(2, Producto::withoutGlobalScopes()->first()->ingredientes);
    }

    public function test_listado_muestra_porciones_y_filtra_por_categoria(): void
    {
        $bebidas = Categoria::factory()->create(['tenant_id' => $this->pizzeria->id, 'nombre' => 'Bebidas']);
        Producto::factory()->create(['tenant_id' => $this->pizzeria->id, 'categoria_id' => $this->pizzas->id, 'nombre' => 'Pizza X']);
        Producto::factory()->create(['tenant_id' => $this->pizzeria->id, 'categoria_id' => $bebidas->id, 'nombre' => 'Jugo Y']);
        Producto::factory()->create(['tenant_id' => $this->cevicheria->id, 'nombre' => 'Ceviche Z']);

        $this->actingAs($this->admin)->get($this->url)
            ->assertSee('Pizza X')->assertSee('Jugo Y')->assertDontSee('Ceviche Z');

        $this->actingAs($this->admin)->get("{$this->url}?categoria={$bebidas->id}")
            ->assertSee('Jugo Y')->assertDontSee('Pizza X');
    }

    // ---------- Validaciones de seguridad multitenant ----------

    public function test_no_acepta_categoria_de_otro_restaurante(): void
    {
        $ajena = Categoria::factory()->create(['tenant_id' => $this->cevicheria->id]);

        $this->actingAs($this->admin)->post($this->url, $this->datosValidos(['categoria_id' => $ajena->id]))
            ->assertSessionHasErrors('categoria_id');
    }

    public function test_no_acepta_ingrediente_de_otro_restaurante(): void
    {
        $ajeno = Ingrediente::factory()->create(['tenant_id' => $this->cevicheria->id]);

        $this->actingAs($this->admin)
            ->post($this->url, $this->datosValidos(['receta' => [['ingrediente_id' => $ajeno->id, 'cantidad' => '5']]]))
            ->assertSessionHasErrors('receta.0.ingrediente_id');
    }

    public function test_no_acepta_ingrediente_repetido_ni_cantidad_invalida(): void
    {
        $this->actingAs($this->admin)->post($this->url, $this->datosValidos(['receta' => [
            ['ingrediente_id' => $this->masa->id, 'cantidad' => '1'],
            ['ingrediente_id' => $this->masa->id, 'cantidad' => '0'],
        ]]))->assertSessionHasErrors(['receta.0.ingrediente_id', 'receta.1.cantidad']);
    }

    public function test_precio_con_mas_de_dos_decimales_es_invalido(): void
    {
        $this->actingAs($this->admin)->post($this->url, $this->datosValidos(['precio' => '8.555']))
            ->assertSessionHasErrors('precio');
    }

    // ---------- Editar ----------

    public function test_editar_reemplaza_la_receta(): void
    {
        $producto = Producto::factory()->create(['tenant_id' => $this->pizzeria->id, 'categoria_id' => $this->pizzas->id]);
        $producto->ingredientes()->attach([$this->masa->id => ['cantidad' => 1], $this->queso->id => ['cantidad' => 200]]);

        $this->actingAs($this->admin)->get("{$this->url}/{$producto->id}/edit")->assertOk();

        // Nueva receta: solo queso, con otra cantidad. La masa debe desaparecer (sync).
        $this->actingAs($this->admin)->put("{$this->url}/{$producto->id}", $this->datosValidos([
            'nombre' => $producto->nombre,
            'receta' => [['ingrediente_id' => $this->queso->id, 'cantidad' => '150']],
        ]))->assertSessionHasNoErrors();

        $receta = $producto->fresh()->ingredientes;
        $this->assertCount(1, $receta);
        $this->assertEquals(150, $receta->first()->pivot->cantidad);
    }

    public function test_no_se_puede_editar_ni_borrar_producto_de_otro_restaurante(): void
    {
        $ajeno = Producto::factory()->create(['tenant_id' => $this->cevicheria->id]);

        $this->actingAs($this->admin)->get("{$this->url}/{$ajeno->id}/edit")->assertNotFound();
        $this->actingAs($this->admin)->delete("{$this->url}/{$ajeno->id}")->assertNotFound();
        $this->assertModelExists($ajeno);
    }

    // ---------- Imágenes ----------

    public function test_sube_reemplaza_y_borra_la_imagen(): void
    {
        $this->actingAs($this->admin)->post($this->url, $this->datosValidos([
            'imagen' => $this->imagenPng('pizza.png'),
        ]))->assertSessionHasNoErrors();

        $producto = Producto::withoutGlobalScopes()->first();
        $primera = $producto->imagen;

        $this->assertStringStartsWith("productos/{$this->pizzeria->id}/", $primera); // carpeta por restaurante
        Storage::disk(ProductoService::DISCO)->assertExists($primera);

        // Reemplazar: la nueva existe y la anterior se borra.
        $this->actingAs($this->admin)->put("{$this->url}/{$producto->id}", $this->datosValidos([
            'imagen' => $this->imagenPng('otra.png'),
        ]));
        $segunda = $producto->fresh()->imagen;
        Storage::disk(ProductoService::DISCO)->assertExists($segunda);
        Storage::disk(ProductoService::DISCO)->assertMissing($primera);

        // Eliminar el producto borra también su imagen.
        $this->actingAs($this->admin)->delete("{$this->url}/{$producto->id}");
        Storage::disk(ProductoService::DISCO)->assertMissing($segunda);
        $this->assertModelMissing($producto);
    }

    public function test_rechaza_archivos_que_no_son_imagen(): void
    {
        $this->actingAs($this->admin)->post($this->url, $this->datosValidos([
            'imagen' => UploadedFile::fake()->create('virus.pdf', 100, 'application/pdf'),
        ]))->assertSessionHasErrors('imagen');
    }

    public function test_imagen_se_sirve_solo_en_su_restaurante(): void
    {
        $this->actingAs($this->admin)->post($this->url, $this->datosValidos([
            'imagen' => $this->imagenPng('pizza.png'),
        ]));
        $producto = Producto::withoutGlobalScopes()->first();

        // Las visitas siguientes son de un invitado (como un cliente que ve el menú).
        $this->app['auth']->forgetGuards();

        $this->get("http://pizzeria.localhost/productos/{$producto->id}/imagen")->assertOk();
        $this->get("http://cevicheria.localhost/productos/{$producto->id}/imagen")->assertNotFound();
    }
}
