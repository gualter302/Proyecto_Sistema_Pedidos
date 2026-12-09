<?php

namespace Tests\Feature;

use App\Enums\EstadoPedido;
use App\Enums\MetodoPago;
use App\Enums\Rol;
use App\Enums\TipoEntrega;
use App\Enums\TipoPago;
use App\Exceptions\PedidoException;
use App\Exceptions\TransicionInvalidaException;
use App\Models\Categoria;
use App\Models\Ingrediente;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use App\Services\FlujoPedidoService;
use App\Services\PedidoService;
use App\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Paso 5.1: pago simulado, cancelación y reembolsos (RF-30, RF-32, RF-33, RN-06 a RN-08).
 */
class PagoTest extends TestCase
{
    use RefreshDatabase;

    private string $base = 'http://pizzeria.localhost';

    private Tenant $pizzeria;

    private User $cliente;

    private User $cocina;

    private Ingrediente $queso;

    private Producto $pizza;

    private FlujoPedidoService $flujo;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-07 13:00');

        $this->pizzeria = Tenant::factory()->create(['slug' => 'pizzeria', 'hora_apertura' => '10:00', 'hora_cierre' => '22:00', 'monto_minimo' => 5, 'costo_envio' => 1.50]);
        $this->cliente = User::factory()->deRestaurante($this->pizzeria)->create();
        $this->cocina = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Cocina)->create();

        $categoria = Categoria::factory()->create(['tenant_id' => $this->pizzeria->id, 'activo' => true]);
        $this->pizza = Producto::factory()->create(['tenant_id' => $this->pizzeria->id, 'categoria_id' => $categoria->id, 'precio' => 8.50]);
        $this->queso = Ingrediente::factory()->create(['tenant_id' => $this->pizzeria->id, 'stock_actual' => 1000, 'stock_reservado' => 0]);
        $this->pizza->ingredientes()->attach($this->queso->id, ['cantidad' => 200]);

        $this->flujo = app(FlujoPedidoService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Pedido delivery de 2 pizzas: total 18.50 (17.00 + 1.50), reserva 400 g de queso. */
    private function pedido(): Pedido
    {
        $tenancy = app(TenantManager::class);
        $tenancy->setTenant($this->pizzeria);
        $pedido = app(PedidoService::class)->crear($this->cliente, [['producto_id' => $this->pizza->id, 'cantidad' => 2]], TipoEntrega::Delivery, 'Calle 1');
        $tenancy->setTenant(null);

        return $pedido;
    }

    public function test_pagar_registra_el_cobro_y_pasa_a_pagado(): void
    {
        $pedido = $this->pedido();

        $this->actingAs($this->cliente)->post("{$this->base}/pedidos/{$pedido->id}/pagar", ['metodo' => 'transferencia'])
            ->assertRedirect("/pedidos/{$pedido->id}")->assertSessionHas('status');

        $pedido->refresh();
        $this->assertSame(EstadoPedido::Pagado, $pedido->estado);

        $pago = $pedido->pagos()->sole();
        $this->assertSame(TipoPago::Pago, $pago->tipo);
        $this->assertSame(MetodoPago::Transferencia, $pago->metodo);
        $this->assertSame('18.50', $pago->monto);
        $this->assertStringStartsWith('SIM-', $pago->referencia);
        $this->assertSame($this->pizzeria->id, $pago->tenant_id);
        $this->assertEquals(18.50, $pedido->saldoPagado());

        $this->actingAs($this->cliente)->get("{$this->base}/pedidos/{$pedido->id}")->assertSee($pago->referencia);
    }

    public function test_no_se_paga_dos_veces(): void
    {
        $pedido = $this->pedido();
        $this->flujo->pagar($pedido, $this->cliente, MetodoPago::Tarjeta);

        $this->expectException(TransicionInvalidaException::class);
        try {
            $this->flujo->pagar(Pedido::withoutGlobalScopes()->find($pedido->id), $this->cliente, MetodoPago::Tarjeta);
        } finally {
            $this->assertSame(1, $pedido->pagos()->count());
        }
    }

    public function test_vencido_el_plazo_no_se_puede_pagar(): void
    {
        $pedido = $this->pedido();
        Carbon::setTestNow(now()->addMinutes(16));

        $this->actingAs($this->cliente)->post("{$this->base}/pedidos/{$pedido->id}/pagar", ['metodo' => 'tarjeta'])
            ->assertSessionHas('error', 'El plazo para pagar este pedido venció. Haz un pedido nuevo.');

        $this->assertSame(EstadoPedido::PendientePago, $pedido->fresh()->estado);
        $this->assertSame(0, $pedido->pagos()->count());
    }

    public function test_cancelar_sin_pagar_libera_stock_sin_reembolso(): void
    {
        $pedido = $this->pedido();

        $this->actingAs($this->cliente)->post("{$this->base}/pedidos/{$pedido->id}/cancelar")->assertSessionHas('status');

        $this->assertSame(EstadoPedido::Cancelado, $pedido->fresh()->estado);
        $this->assertEquals(0, $this->queso->fresh()->stock_reservado);
        $this->assertSame(0, $pedido->pagos()->count());
    }

    public function test_cancelar_pagado_reembolsa_el_100_por_ciento(): void
    {
        $pedido = $this->pedido();
        $this->flujo->pagar($pedido, $this->cliente, MetodoPago::Tarjeta);

        $this->actingAs($this->cliente)->post("{$this->base}/pedidos/{$pedido->id}/cancelar")
            ->assertSessionHas('status', "Pedido {$pedido->numero()} cancelado. Se registró el reembolso de \$18.50.");

        $reembolso = $pedido->pagos()->where('tipo', TipoPago::Reembolso)->sole();
        $this->assertSame('18.50', $reembolso->monto);
        $this->assertSame(MetodoPago::Tarjeta, $reembolso->metodo); // se devuelve por el mismo medio
        $this->assertEquals(0, $pedido->fresh()->saldoPagado());
        $this->assertEquals(0, $this->queso->fresh()->stock_reservado);
    }

    public function test_en_preparacion_ya_no_se_puede_cancelar(): void
    {
        $pedido = $this->pedido();
        $this->flujo->pagar($pedido, $this->cliente, MetodoPago::Tarjeta);
        $this->flujo->aceptar($pedido, $this->cocina);

        $this->actingAs($this->cliente)->get("{$this->base}/pedidos/{$pedido->id}")->assertDontSee('Cancelar pedido');
        $this->actingAs($this->cliente)->post("{$this->base}/pedidos/{$pedido->id}/cancelar")
            ->assertSessionHas('error', 'El pedido está «En preparación»: esa acción ya no es posible.');

        $this->assertSame(EstadoPedido::EnPreparacion, $pedido->fresh()->estado);
    }

    public function test_el_rechazo_de_la_cocina_reembolsa(): void
    {
        $pedido = $this->pedido();
        $this->flujo->pagar($pedido, $this->cliente, MetodoPago::Tarjeta);

        $this->flujo->rechazar($pedido, $this->cocina, 'Sin gas');

        $this->assertSame(1, $pedido->pagos()->where('tipo', TipoPago::Reembolso)->count());
        $this->assertEquals(0, $pedido->fresh()->saldoPagado());
    }

    public function test_otro_cliente_no_paga_ni_cancela_pedidos_ajenos(): void
    {
        $pedido = $this->pedido();
        $otro = User::factory()->deRestaurante($this->pizzeria)->create();

        $this->actingAs($otro)->post("{$this->base}/pedidos/{$pedido->id}/pagar", ['metodo' => 'tarjeta'])->assertForbidden();
        $this->actingAs($otro)->post("{$this->base}/pedidos/{$pedido->id}/cancelar")->assertForbidden();
        $this->actingAs($this->cocina)->post("{$this->base}/pedidos/{$pedido->id}/pagar", ['metodo' => 'tarjeta'])->assertForbidden(); // rol:cliente

        $this->assertSame(EstadoPedido::PendientePago, $pedido->fresh()->estado);
    }

    public function test_metodo_de_pago_invalido(): void
    {
        $pedido = $this->pedido();

        $this->actingAs($this->cliente)->post("{$this->base}/pedidos/{$pedido->id}/pagar", ['metodo' => 'bitcoin'])
            ->assertSessionHasErrors('metodo');
    }
}
