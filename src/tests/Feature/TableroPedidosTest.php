<?php

namespace Tests\Feature;

use App\Enums\EstadoPedido;
use App\Enums\MetodoPago;
use App\Enums\Rol;
use App\Enums\TipoEntrega;
use App\Http\Middleware\EnsureRol;
use App\Livewire\TableroPedidos;
use App\Models\Categoria;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use App\Services\FlujoPedidoService;
use App\Services\PedidoService;
use App\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Paso 6.1: tablero de pedidos en vivo con Livewire (RF-35, RF-36).
 *
 * Livewire::test() monta el componente y permite llamar sus métodos como si fueran clics,
 * sin navegador. No pasa por los middleware HTTP, por eso fijamos el restaurante a mano.
 */
class TableroPedidosTest extends TestCase
{
    use RefreshDatabase;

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
        app(TenantManager::class)->setTenant($this->pizzeria);

        $this->cliente = User::factory()->deRestaurante($this->pizzeria)->create();
        $this->cocina = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Cocina)->create(['name' => 'Chef Ana']);
        $this->repartidor = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Repartidor)->create();
        $this->pizza = Producto::factory()->create(['categoria_id' => Categoria::factory()->create(['activo' => true])->id, 'nombre' => 'Pizza Margarita', 'precio' => 8.50]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pedidoPagado(TipoEntrega $tipo = TipoEntrega::Delivery): Pedido
    {
        $pedido = app(PedidoService::class)->crear($this->cliente, [['producto_id' => $this->pizza->id, 'cantidad' => 1]], $tipo, 'Calle 1');

        return app(FlujoPedidoService::class)->pagar($pedido, $this->cliente, MetodoPago::Tarjeta);
    }

    public function test_la_pagina_monta_el_componente_con_polling(): void
    {
        $this->actingAs($this->cocina)->get('http://pizzeria.localhost/gestion/pedidos')
            ->assertOk()
            ->assertSeeLivewire(TableroPedidos::class)
            ->assertSee('wire:poll.5s.visible', false);
    }

    public function test_cocina_acepta_y_marca_listo_sin_recargar(): void
    {
        $pedido = $this->pedidoPagado();

        Livewire::actingAs($this->cocina)->test(TableroPedidos::class)
            ->assertSee($pedido->numero())
            ->assertSee('Aceptar y preparar')
            ->call('aceptar', $pedido->id)
            ->assertSet('mensaje', "Pedido {$pedido->numero()} aceptado: en preparación.")
            ->assertSee('Marcar listo')          // el render se actualizó en la misma respuesta
            ->call('marcarListo', $pedido->id)
            ->assertSet('error', null);

        $this->assertSame(EstadoPedido::Listo, $pedido->fresh()->estado);
    }

    public function test_rechazar_exige_motivo(): void
    {
        $pedido = $this->pedidoPagado();

        Livewire::actingAs($this->cocina)->test(TableroPedidos::class)
            ->call('rechazar', $pedido->id, '   ')
            ->assertSet('error', 'Escribe el motivo del rechazo.')
            ->call('rechazar', $pedido->id, 'Sin gas')
            ->assertSet('mensaje', "Pedido {$pedido->numero()} rechazado.");

        $this->assertSame(EstadoPedido::Rechazado, $pedido->fresh()->estado);
    }

    public function test_el_repartidor_ve_solo_lo_suyo_y_reparte(): void
    {
        $pagado = $this->pedidoPagado();
        $listo = $this->pedidoPagado();
        app(FlujoPedidoService::class)->aceptar($listo, $this->cocina);
        app(FlujoPedidoService::class)->marcarListo($listo, $this->cocina);

        Livewire::actingAs($this->repartidor)->test(TableroPedidos::class)
            ->assertDontSee($pagado->numero())   // aún no le corresponde
            ->assertSee($listo->numero())
            ->call('tomar', $listo->id)
            ->assertSee('Marcar entregado')
            ->call('entregar', $listo->id)
            ->assertSet('mensaje', "Pedido {$listo->numero()} entregado.");

        $this->assertSame(EstadoPedido::Entregado, $listo->fresh()->estado);
    }

    public function test_si_otro_se_adelanto_muestra_aviso(): void
    {
        $pedido = $this->pedidoPagado();
        $tablero = Livewire::actingAs($this->cocina)->test(TableroPedidos::class); // pantalla abierta

        app(FlujoPedidoService::class)->aceptar($pedido, User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Cocina)->create());

        $tablero->call('aceptar', $pedido->id)
            ->assertSet('error', "El pedido {$pedido->numero()} está «En preparación»: esa acción ya no aplica.");
    }

    public function test_un_rol_sin_permiso_no_ejecuta_acciones(): void
    {
        $pedido = $this->pedidoPagado();

        Livewire::actingAs($this->repartidor)->test(TableroPedidos::class)
            ->call('aceptar', $pedido->id)
            ->assertSet('mensaje', null);

        $this->assertSame(EstadoPedido::Pagado, $pedido->fresh()->estado);
    }

    public function test_pedidos_de_otro_restaurante_no_existen_para_el_componente(): void
    {
        $ajeno = $this->pedidoPagado();
        $otro = Tenant::factory()->create();
        Pedido::withoutGlobalScopes()->whereKey($ajeno->id)->update(['tenant_id' => $otro->id]);

        // El global scope no lo encuentra: Livewire responde 404 y no se toca nada.
        Livewire::actingAs($this->cocina)->test(TableroPedidos::class)->call('aceptar', $ajeno->id)->assertStatus(404);

        $this->assertSame(EstadoPedido::Pagado, Pedido::withoutGlobalScopes()->find($ajeno->id)->estado);
    }

    public function test_el_rol_se_vuelve_a_exigir_en_las_llamadas_ajax(): void
    {
        $this->assertContains(EnsureRol::class, Livewire::getPersistentMiddleware());

        $this->actingAs($this->cliente)->get('http://pizzeria.localhost/gestion/pedidos')->assertForbidden();
    }
}
