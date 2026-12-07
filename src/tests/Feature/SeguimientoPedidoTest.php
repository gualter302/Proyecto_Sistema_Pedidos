<?php

namespace Tests\Feature;

use App\Enums\EstadoPedido;
use App\Enums\MetodoPago;
use App\Enums\Rol;
use App\Enums\TipoEntrega;
use App\Livewire\CampanaNotificaciones;
use App\Livewire\SeguimientoPedido;
use App\Models\Categoria;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\EstadoPedidoCambiado;
use App\Services\FlujoPedidoService;
use App\Services\PedidoService;
use App\Services\TiempoEstimadoService;
use App\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Paso 6.2: seguimiento en vivo (RF-37), notificaciones al cliente (RF-38)
 * y tiempo estimado según la carga de la cocina (RF-39).
 */
class SeguimientoPedidoTest extends TestCase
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

    private function flujo(): FlujoPedidoService
    {
        return app(FlujoPedidoService::class);
    }

    private function pedido(TipoEntrega $tipo = TipoEntrega::Delivery, ?User $cliente = null): Pedido
    {
        return app(PedidoService::class)->crear($cliente ?? $this->cliente, [['producto_id' => $this->pizza->id, 'cantidad' => 1]], $tipo, 'Calle 1');
    }

    private function pedidoPagado(TipoEntrega $tipo = TipoEntrega::Delivery): Pedido
    {
        return $this->flujo()->pagar($this->pedido($tipo), $this->cliente, MetodoPago::Tarjeta);
    }

    // ===== Tiempo estimado (RF-39) =====

    public function test_el_tiempo_estimado_crece_con_la_cola_de_la_cocina(): void
    {
        $tiempos = app(TiempoEstimadoService::class);

        $primero = $this->pedidoPagado();
        $segundo = $this->pedidoPagado();
        $tercero = $this->pedidoPagado(TipoEntrega::Retiro);

        // 15 de cocina + 5 por cada pedido adelante (+ 20 de reparto si es delivery).
        $this->assertSame(15 + 20, $tiempos->minutosRestantes($primero));
        $this->assertSame(15 + 5 + 20, $tiempos->minutosRestantes($segundo));
        $this->assertSame(15 + 10, $tiempos->minutosRestantes($tercero));

        // Cuando el primero sale de la cocina, los demás avanzan en la cola.
        $this->flujo()->aceptar($primero, $this->cocina);
        $this->flujo()->marcarListo($primero, $this->cocina);
        $this->assertSame(20, $tiempos->minutosRestantes($primero->fresh()));   // solo falta el reparto
        $this->assertSame(15 + 20, $tiempos->minutosRestantes($segundo->fresh()));
    }

    public function test_tiempo_estimado_en_los_demas_estados(): void
    {
        $tiempos = app(TiempoEstimadoService::class);
        $this->pedidoPagado();                                     // uno en cola
        $pendiente = $this->pedido();

        $this->assertSame(15 + 5 + 20, $tiempos->minutosRestantes($pendiente)); // como si pagara ahora

        $retiro = $this->pedidoPagado(TipoEntrega::Retiro);
        $this->flujo()->aceptar($retiro, $this->cocina);
        $this->flujo()->marcarListo($retiro, $this->cocina);
        $this->assertSame(0, $tiempos->minutosRestantes($retiro->fresh()));     // ya puede retirarlo

        $this->flujo()->entregar($retiro, $this->cocina);
        $this->assertNull($tiempos->minutosRestantes($retiro->fresh()));        // terminado
    }

    // ===== Notificaciones (RF-38) =====

    public function test_el_cliente_recibe_una_notificacion_por_cada_cambio_del_personal(): void
    {
        $pedido = $this->pedidoPagado();   // pagar lo hizo él mismo: sin aviso
        $this->assertCount(0, $this->cliente->notifications);

        $this->flujo()->aceptar($pedido, $this->cocina);
        $this->flujo()->marcarListo($pedido, $this->cocina);
        $this->flujo()->tomar($pedido, $this->repartidor);
        $this->flujo()->entregar($pedido, $this->repartidor);

        $avisos = $this->cliente->fresh()->notifications()->reorder()->oldest()->get();
        $this->assertSame(
            [EstadoPedido::EnPreparacion->value, EstadoPedido::Listo->value, EstadoPedido::EnCamino->value, EstadoPedido::Entregado->value],
            $avisos->map(fn ($n) => $n->data['estado'])->all(),
        );
        $this->assertSame($pedido->id, $avisos->first()->data['pedido_id']);
        $this->assertSame(EstadoPedidoCambiado::class, $avisos->first()->type);
    }

    public function test_no_se_notifica_lo_que_hizo_el_propio_cliente(): void
    {
        $pedido = $this->pedidoPagado();
        $this->flujo()->cancelar($pedido, $this->cliente);

        $this->assertCount(0, $this->cliente->fresh()->notifications);
    }

    public function test_el_rechazo_y_la_expiracion_avisan_con_motivo(): void
    {
        $rechazado = $this->pedidoPagado();
        $this->flujo()->rechazar($rechazado, $this->cocina, 'Sin gas');

        $vencido = $this->pedido();
        Carbon::setTestNow(now()->addMinutes(20));
        $this->flujo()->expirar($vencido);   // lo hace el sistema (usuario null)

        $avisos = $this->cliente->fresh()->notifications()->reorder()->oldest()->get();
        $this->assertCount(2, $avisos);
        $this->assertSame('Sin gas', $avisos[0]->data['motivo']);
        $this->assertStringContainsString('rechazó', $avisos[0]->data['mensaje']);
        $this->assertSame(EstadoPedido::Expirado->value, $avisos[1]->data['estado']);
    }

    // ===== Componente de seguimiento (RF-37) =====

    public function test_el_detalle_del_pedido_muestra_el_seguimiento_en_vivo(): void
    {
        $pedido = $this->pedidoPagado();

        $this->actingAs($this->cliente)->get("http://pizzeria.localhost/pedidos/{$pedido->id}")
            ->assertOk()
            ->assertSeeLivewire(SeguimientoPedido::class)
            ->assertSee('wire:poll.10s.visible', false)
            ->assertSee('Tiempo estimado');
    }

    public function test_el_seguimiento_recarga_la_pagina_cuando_cambia_el_estado(): void
    {
        $pedido = $this->pedidoPagado();

        $componente = Livewire::actingAs($this->cliente)->test(SeguimientoPedido::class, ['pedido' => $pedido])
            ->assertSee('~35 min')
            ->assertDontSee('Chef Ana');   // el cliente no ve qué empleado actuó

        $this->flujo()->aceptar($pedido, $this->cocina);

        // El siguiente "poll" detecta el cambio y pide recargar para actualizar los botones.
        $componente->call('$refresh')
            ->assertSee('En preparación');
        $this->assertStringContainsString('window.location.reload()', json_encode($componente->effects['xjs'] ?? []));
    }

    public function test_el_personal_ve_quien_hizo_cada_cambio_y_al_terminar_se_apaga_el_polling(): void
    {
        $pedido = $this->pedidoPagado(TipoEntrega::Retiro);
        $this->flujo()->aceptar($pedido, $this->cocina);
        $this->flujo()->marcarListo($pedido, $this->cocina);
        $this->flujo()->entregar($pedido, $this->cocina);

        Livewire::actingAs($this->cocina)->test(SeguimientoPedido::class, ['pedido' => $pedido->fresh()])
            ->assertSee('Chef Ana')
            ->assertDontSee('wire:poll', false);
    }

    public function test_otro_cliente_no_puede_seguir_un_pedido_ajeno(): void
    {
        $pedido = $this->pedidoPagado();
        $otro = User::factory()->deRestaurante($this->pizzeria)->create();

        Livewire::actingAs($otro)->test(SeguimientoPedido::class, ['pedido' => $pedido])
            ->assertForbidden();
    }

    // ===== Campana (RF-38) =====

    public function test_la_campana_muestra_las_no_leidas_y_abre_el_pedido(): void
    {
        $pedido = $this->pedidoPagado();
        $this->flujo()->aceptar($pedido, $this->cocina);
        $aviso = $this->cliente->fresh()->notifications()->first();

        Livewire::actingAs($this->cliente)->test(CampanaNotificaciones::class)
            ->assertViewHas('sinLeer', 1)
            ->assertSee("¡La cocina está preparando tu pedido {$pedido->numero()}!")
            ->call('abrir', $aviso->id)
            ->assertRedirect(route('pedidos.show', $pedido->id));

        $this->assertNotNull($aviso->fresh()->read_at);
    }

    public function test_marcar_todas_como_leidas(): void
    {
        $pedido = $this->pedidoPagado();
        $this->flujo()->aceptar($pedido, $this->cocina);
        $this->flujo()->marcarListo($pedido, $this->cocina);

        Livewire::actingAs($this->cliente)->test(CampanaNotificaciones::class)
            ->assertViewHas('sinLeer', 2)
            ->call('marcarTodasLeidas')
            ->assertViewHas('sinLeer', 0);
    }

    public function test_no_se_pueden_abrir_notificaciones_de_otro_usuario(): void
    {
        $pedido = $this->pedidoPagado();
        $this->flujo()->aceptar($pedido, $this->cocina);
        $ajena = $this->cliente->fresh()->notifications()->first();
        $otro = User::factory()->deRestaurante($this->pizzeria)->create();

        Livewire::actingAs($otro)->test(CampanaNotificaciones::class)
            ->call('abrir', $ajena->id)
            ->assertStatus(404);

        $this->assertNull($ajena->fresh()->read_at);
    }

    public function test_la_campana_aparece_solo_para_clientes(): void
    {
        $this->actingAs($this->cliente)->get('http://pizzeria.localhost/mis-pedidos')
            ->assertSeeLivewire(CampanaNotificaciones::class);

        $this->actingAs($this->cocina)->get('http://pizzeria.localhost/gestion/pedidos')
            ->assertDontSeeLivewire(CampanaNotificaciones::class);
    }
}
