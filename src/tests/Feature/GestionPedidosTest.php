<?php

namespace Tests\Feature;

use App\Enums\EstadoPedido;
use App\Enums\MetodoPago;
use App\Enums\Rol;
use App\Enums\TipoEntrega;
use App\Models\Categoria;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use App\Services\FlujoPedidoService;
use App\Services\PedidoService;
use App\Tenancy\TenantManager;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Paso 4.2: tablero de pedidos del personal y botones de transición por HTTP.
 */
class GestionPedidosTest extends TestCase
{
    use RefreshDatabase;

    private string $base = 'http://pizzeria.localhost';

    private Tenant $pizzeria;

    private User $cliente;

    private User $cocina;

    private User $repartidor;

    private Producto $pizza;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-07 13:00');

        $this->pizzeria = Tenant::factory()->create(['slug' => 'pizzeria', 'hora_apertura' => '10:00', 'hora_cierre' => '22:00', 'monto_minimo' => 5, 'costo_envio' => 1]);
        $this->cliente = User::factory()->deRestaurante($this->pizzeria)->create();
        $this->cocina = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Cocina)->create();
        $this->repartidor = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Repartidor)->create();

        $categoria = Categoria::factory()->create(['tenant_id' => $this->pizzeria->id, 'activo' => true]);
        $this->pizza = Producto::factory()->create(['tenant_id' => $this->pizzeria->id, 'categoria_id' => $categoria->id, 'nombre' => 'Pizza Margarita', 'precio' => 8.50]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Crea un pedido pagado como lo haría la app (con el restaurante activo solo durante la creación). */
    private function pedidoPagado(TipoEntrega $tipo = TipoEntrega::Delivery): Pedido
    {
        $tenancy = app(TenantManager::class);
        $tenancy->setTenant($this->pizzeria);
        $pedido = app(PedidoService::class)->crear($this->cliente, [['producto_id' => $this->pizza->id, 'cantidad' => 1]], $tipo, 'Calle 1');
        app(FlujoPedidoService::class)->pagar($pedido, $this->cliente, MetodoPago::Tarjeta);
        $tenancy->setTenant(null);

        return $pedido;
    }

    public function test_solo_el_personal_entra_al_tablero(): void
    {
        $this->actingAs($this->cliente)->get("{$this->base}/gestion/pedidos")->assertForbidden();
        $this->actingAs($this->cocina)->get("{$this->base}/gestion/pedidos")->assertOk()->assertSee('Pedidos en curso');
    }

    public function test_cocina_ve_los_pagados_con_su_boton_y_el_repartidor_no(): void
    {
        $pedido = $this->pedidoPagado();

        $this->actingAs($this->cocina)->get("{$this->base}/gestion/pedidos")
            ->assertSee($pedido->numero())->assertSee('Aceptar y preparar')->assertSee('Pizza Margarita');

        // El repartidor solo ve pedidos listos: este aún no le corresponde.
        $this->actingAs($this->repartidor)->get("{$this->base}/gestion/pedidos")
            ->assertDontSee($pedido->numero());
    }

    public function test_flujo_completo_por_http(): void
    {
        $pedido = $this->pedidoPagado();
        $url = "{$this->base}/pedidos/{$pedido->id}";

        $this->actingAs($this->cocina)->post("{$url}/aceptar")->assertSessionHas('status');
        $this->actingAs($this->cocina)->post("{$url}/listo")->assertSessionHas('status');

        $this->actingAs($this->repartidor)->get("{$this->base}/gestion/pedidos")->assertSee('Tomar pedido');
        $this->actingAs($this->repartidor)->post("{$url}/tomar")->assertSessionHas('status');
        $this->actingAs($this->repartidor)->post("{$url}/entregar")->assertSessionHas('status');

        $this->assertSame(EstadoPedido::Entregado, $pedido->fresh()->estado);

        // El cliente ve el seguimiento en el detalle de su pedido.
        $this->actingAs($this->cliente)->get($url)->assertOk()->assertSee('Seguimiento')->assertSee('En camino')->assertSee('Entregado');
    }

    public function test_rol_equivocado_recibe_403_y_no_cambia_nada(): void
    {
        $pedido = $this->pedidoPagado();

        $this->actingAs($this->repartidor)->post("{$this->base}/pedidos/{$pedido->id}/aceptar")->assertForbidden();
        $this->actingAs($this->cliente)->post("{$this->base}/pedidos/{$pedido->id}/aceptar")->assertForbidden();

        $this->assertSame(EstadoPedido::Pagado, $pedido->fresh()->estado);
    }

    public function test_si_el_pedido_ya_cambio_se_avisa_sin_error(): void
    {
        $pedido = $this->pedidoPagado();
        $otraCocina = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Cocina)->create();

        $this->actingAs($this->cocina)->post("{$this->base}/pedidos/{$pedido->id}/aceptar");
        $this->actingAs($otraCocina)->post("{$this->base}/pedidos/{$pedido->id}/aceptar")
            ->assertSessionHas('error', "El pedido {$pedido->numero()} está «En preparación»: esa acción ya no aplica.");
    }

    public function test_rechazar_por_http_exige_motivo(): void
    {
        $pedido = $this->pedidoPagado();
        $url = "{$this->base}/pedidos/{$pedido->id}/rechazar";

        $this->actingAs($this->cocina)->post($url, ['motivo' => ''])->assertSessionHasErrors('motivo');
        $this->actingAs($this->cocina)->post($url, ['motivo' => 'Sin gas'])->assertSessionHas('status');

        $this->assertSame(EstadoPedido::Rechazado, $pedido->fresh()->estado);
        $this->actingAs($this->cliente)->get("{$this->base}/pedidos/{$pedido->id}")->assertSee('Motivo: Sin gas');
    }

    public function test_no_se_actua_sobre_pedidos_de_otro_restaurante(): void
    {
        $pedido = $this->pedidoPagado();
        $cevicheria = Tenant::factory()->create(['slug' => 'cevicheria']);
        $cocinaAjena = User::factory()->deRestaurante($cevicheria)->conRol(Rol::Cocina)->create();

        $this->actingAs($cocinaAjena)->post("http://cevicheria.localhost/pedidos/{$pedido->id}/aceptar")->assertNotFound();
        $this->assertSame(EstadoPedido::Pagado, $pedido->fresh()->estado);
    }

    public function test_el_seeder_de_demo_crea_pedidos_en_varios_estados(): void
    {
        Carbon::setTestNow(); // el seeder usa el reloj real
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class); // idempotente

        $pizzeria = Tenant::where('slug', 'pizzeria')->first();
        $porEstado = Pedido::withoutGlobalScopes()->where('tenant_id', $pizzeria->id)
            ->pluck('estado')->map->value->countBy()->sortKeys()->all();

        // Revisión final: una semana de historial (15 entregados + rechazado, cancelado y
        // expirado) y un pedido activo en cada estado del tablero (2 pagados).
        $this->assertSame([
            'cancelado' => 1, 'en_camino' => 1, 'en_preparacion' => 1, 'entregado' => 15, 'expirado' => 1,
            'listo' => 1, 'pagado' => 2, 'pendiente_pago' => 1, 'rechazado' => 1,
        ], $porEstado);
    }
}
