<?php

namespace Tests\Feature;

use App\Enums\EstadoPedido;
use App\Enums\Rol;
use App\Models\Categoria;
use App\Models\Ingrediente;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Paso 3.2: carrito en sesión, confirmar pedido y "mis pedidos" (RF-16, RF-17, RF-21).
 */
class CarritoPedidoTest extends TestCase
{
    use RefreshDatabase;

    private string $base = 'http://pizzeria.localhost';

    private Tenant $pizzeria;

    private User $cliente;

    private Producto $pizza;

    private Ingrediente $masa;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-06 13:00');

        $this->pizzeria = Tenant::factory()->create([
            'slug' => 'pizzeria', 'hora_apertura' => '10:00', 'hora_cierre' => '22:00', 'costo_envio' => 1.50, 'monto_minimo' => 5,
        ]);
        $this->cliente = User::factory()->deRestaurante($this->pizzeria)->create();

        $categoria = Categoria::factory()->create(['tenant_id' => $this->pizzeria->id, 'activo' => true]);
        $this->pizza = Producto::factory()->create(['tenant_id' => $this->pizzeria->id, 'categoria_id' => $categoria->id, 'nombre' => 'Pizza Margarita', 'precio' => 8.50]);
        $this->masa = Ingrediente::factory()->create(['tenant_id' => $this->pizzeria->id, 'stock_actual' => 3, 'stock_reservado' => 0]);
        $this->pizza->ingredientes()->attach($this->masa->id, ['cantidad' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function agregar(int $cantidad = 1): void
    {
        $this->actingAs($this->cliente)->post("{$this->base}/carrito/{$this->pizza->id}", ['cantidad' => $cantidad])
            ->assertSessionHas('status');
    }

    public function test_el_cliente_ve_el_boton_agregar_y_los_demas_no(): void
    {
        $this->get("{$this->base}/menu")->assertDontSee('Agregar</button>', false)->assertSee('inicia sesión');

        $this->actingAs($this->cliente)->get("{$this->base}/menu")->assertSee('Agregar</button>', false);

        $cocina = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Cocina)->create();
        $this->actingAs($cocina)->get("{$this->base}/menu")->assertDontSee('Agregar</button>', false);
        $this->actingAs($cocina)->post("{$this->base}/carrito/{$this->pizza->id}", ['cantidad' => 1])->assertForbidden();
    }

    public function test_agregar_actualizar_y_quitar_del_carrito(): void
    {
        $this->agregar(2);
        $this->agregar(1); // se acumula

        $this->actingAs($this->cliente)->get("{$this->base}/carrito")
            ->assertOk()->assertSee('Pizza Margarita')->assertSee('25.50');

        $this->actingAs($this->cliente)->patch("{$this->base}/carrito/{$this->pizza->id}", ['cantidad' => 1, 'notas' => 'Bien cocida'])
            ->assertRedirect('/carrito');
        $this->actingAs($this->cliente)->get("{$this->base}/carrito")->assertSee('Bien cocida')->assertSee('8.50');

        $this->actingAs($this->cliente)->delete("{$this->base}/carrito/{$this->pizza->id}");
        $this->actingAs($this->cliente)->get("{$this->base}/carrito")->assertSee('Tu carrito está vacío');
    }

    public function test_no_se_agrega_un_producto_pausado_ni_de_otro_restaurante(): void
    {
        $this->pizza->update(['disponible' => false]);
        $this->actingAs($this->cliente)->post("{$this->base}/carrito/{$this->pizza->id}", ['cantidad' => 1])->assertNotFound();

        $ajeno = Producto::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
        $this->actingAs($this->cliente)->post("{$this->base}/carrito/{$ajeno->id}", ['cantidad' => 1])->assertNotFound();
    }

    public function test_confirmar_crea_el_pedido_vacia_el_carrito_y_reserva(): void
    {
        $this->agregar(2);

        $respuesta = $this->actingAs($this->cliente)->post("{$this->base}/pedidos", [
            'tipo_entrega' => 'delivery', 'direccion' => 'Av. Principal 123', 'notas' => 'Timbre dañado',
        ]);

        $pedido = Pedido::withoutGlobalScopes()->sole();
        $respuesta->assertRedirect("/pedidos/{$pedido->id}")->assertSessionHas('status');

        $this->assertSame(EstadoPedido::PendientePago, $pedido->estado);
        $this->assertSame('18.50', $pedido->total); // 17.00 + 1.50 de envío
        $this->assertEquals(2, $this->masa->fresh()->stock_reservado);

        $this->actingAs($this->cliente)->get("{$this->base}/carrito")->assertSee('Tu carrito está vacío');
        $this->actingAs($this->cliente)->get("{$this->base}/pedidos/{$pedido->id}")
            ->assertOk()->assertSee($pedido->numero())->assertSee('Av. Principal 123')->assertSee('Pendiente de pago');
    }

    public function test_delivery_sin_direccion_es_rechazado(): void
    {
        $this->agregar();

        $this->actingAs($this->cliente)->post("{$this->base}/pedidos", ['tipo_entrega' => 'delivery'])
            ->assertSessionHasErrors('direccion');
        $this->assertSame(0, Pedido::withoutGlobalScopes()->count());
    }

    public function test_si_una_regla_falla_vuelve_al_carrito_con_el_motivo(): void
    {
        $this->agregar(5); // solo hay masa para 3

        $this->actingAs($this->cliente)->post("{$this->base}/pedidos", ['tipo_entrega' => 'retiro'])
            ->assertRedirect('/carrito')
            ->assertSessionHas('error', 'No hay stock suficiente para: Pizza Margarita.');

        // El carrito se conserva para que el cliente lo corrija.
        $this->actingAs($this->cliente)->get("{$this->base}/carrito")->assertSee('Pizza Margarita');
        $this->assertSame(0, Pedido::withoutGlobalScopes()->count());
    }

    public function test_carrito_vacio_no_crea_pedido(): void
    {
        $this->actingAs($this->cliente)->post("{$this->base}/pedidos", ['tipo_entrega' => 'retiro'])
            ->assertRedirect('/carrito')->assertSessionHas('error', 'Tu carrito está vacío.');
    }

    public function test_mis_pedidos_muestra_solo_los_propios(): void
    {
        $this->agregar();
        $this->actingAs($this->cliente)->post("{$this->base}/pedidos", ['tipo_entrega' => 'retiro']);
        $mio = Pedido::withoutGlobalScopes()->sole();

        $otro = User::factory()->deRestaurante($this->pizzeria)->create();
        $this->flushSession(); // quita el mensaje flash "¡Pedido #000001 creado!" del request anterior
        $this->actingAs($otro)->get("{$this->base}/mis-pedidos")->assertOk()->assertDontSee($mio->numero());
        $this->actingAs($otro)->get("{$this->base}/pedidos/{$mio->id}")->assertForbidden(); // PedidoPolicy

        $this->actingAs($this->cliente)->get("{$this->base}/mis-pedidos")->assertSee($mio->numero());

        // El personal del restaurante sí puede verlo.
        $cocina = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Cocina)->create();
        $this->actingAs($cocina)->get("{$this->base}/pedidos/{$mio->id}")->assertOk();
    }

    public function test_el_carrito_es_independiente_por_restaurante(): void
    {
        $this->agregar(2);

        $cevicheria = Tenant::factory()->create(['slug' => 'cevicheria']);
        $clienteCevicheria = User::factory()->deRestaurante($cevicheria)->create();

        $this->actingAs($clienteCevicheria)->get('http://cevicheria.localhost/carrito')
            ->assertSee('Tu carrito está vacío');
    }
}
