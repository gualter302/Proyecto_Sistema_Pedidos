<?php

namespace Tests\Feature;

use App\Enums\EstadoPedido;
use App\Enums\Rol;
use App\Enums\TipoEntrega;
use App\Enums\TipoMovimiento;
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
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Fase 4: máquina de estados, historial y efectos en el stock (RF-22 a RF-29, RN-09).
 */
class FlujoPedidoTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $pizzeria;

    private FlujoPedidoService $flujo;

    private User $cliente;

    private User $cocina;

    private User $repartidor;

    private User $admin;

    private Ingrediente $queso;

    private Producto $pizza;   // 200 g de queso, $8.50

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-07 13:00');

        $this->pizzeria = Tenant::factory()->create(['hora_apertura' => '10:00', 'hora_cierre' => '22:00', 'monto_minimo' => 5, 'costo_envio' => 1.50]);
        app(TenantManager::class)->setTenant($this->pizzeria);
        $this->flujo = app(FlujoPedidoService::class);

        $this->cliente = User::factory()->deRestaurante($this->pizzeria)->create();
        $this->cocina = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Cocina)->create();
        $this->repartidor = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Repartidor)->create();
        $this->admin = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Admin)->create();

        $this->queso = Ingrediente::factory()->create(['unidad' => 'g', 'stock_actual' => 1000, 'stock_reservado' => 0]);
        $this->pizza = Producto::factory()->create(['categoria_id' => Categoria::factory()->create(['activo' => true])->id, 'precio' => 8.50]);
        $this->pizza->ingredientes()->attach($this->queso->id, ['cantidad' => 200]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Crea un pedido de 2 pizzas (400 g de queso reservados) y lo deja en el estado pedido. */
    private function pedido(TipoEntrega $tipo = TipoEntrega::Delivery, EstadoPedido $hasta = EstadoPedido::Pagado): Pedido
    {
        $pedido = app(PedidoService::class)->crear($this->cliente, [['producto_id' => $this->pizza->id, 'cantidad' => 2]], $tipo, 'Calle 1');

        // El pago llega en la Fase 5; por ahora lo simulamos con una transición del sistema.
        if ($hasta !== EstadoPedido::PendientePago) {
            $this->flujo->cambiarEstado($pedido, EstadoPedido::Pagado, null, 'Pago simulado (test)');
        }

        return $pedido;
    }

    public function test_la_maquina_de_estados_define_las_transiciones(): void
    {
        $this->assertTrue(EstadoPedido::Pagado->puedePasarA(EstadoPedido::EnPreparacion));
        $this->assertTrue(EstadoPedido::Listo->puedePasarA(EstadoPedido::Entregado));
        $this->assertFalse(EstadoPedido::PendientePago->puedePasarA(EstadoPedido::EnPreparacion)); // sin pagar no se cocina
        $this->assertFalse(EstadoPedido::EnPreparacion->puedePasarA(EstadoPedido::Cancelado));     // RN-07
        $this->assertFalse(EstadoPedido::Entregado->puedePasarA(EstadoPedido::EnCamino));

        foreach ([EstadoPedido::Entregado, EstadoPedido::Cancelado, EstadoPedido::Rechazado, EstadoPedido::Expirado] as $final) {
            $this->assertTrue($final->esFinal());
        }
        $this->assertFalse(EstadoPedido::Listo->esFinal());
    }

    public function test_crear_un_pedido_registra_el_primer_historial(): void
    {
        $pedido = $this->pedido(hasta: EstadoPedido::PendientePago);

        $inicio = $pedido->historial()->sole();
        $this->assertNull($inicio->estado_anterior);
        $this->assertSame(EstadoPedido::PendientePago, $inicio->estado_nuevo);
        $this->assertSame($this->cliente->id, $inicio->user_id);
    }

    public function test_flujo_completo_de_delivery_con_historial_y_stock(): void
    {
        $pedido = $this->pedido();
        $this->assertEquals(400, $this->queso->fresh()->stock_reservado);

        // Cocina acepta: el stock reservado se descuenta de verdad (RF-29).
        $this->flujo->aceptar($pedido, $this->cocina);
        $this->assertSame(EstadoPedido::EnPreparacion, $pedido->estado);
        $this->assertEquals(600, $this->queso->fresh()->stock_actual);
        $this->assertEquals(0, $this->queso->fresh()->stock_reservado);

        $this->flujo->marcarListo($pedido, $this->cocina);
        $this->flujo->tomar($pedido, $this->repartidor);
        $this->assertSame($this->repartidor->id, $pedido->repartidor_id);

        $this->flujo->entregar($pedido, $this->repartidor);
        $this->assertSame(EstadoPedido::Entregado, $pedido->fresh()->estado);

        // RF-28: todo el recorrido queda registrado, con quién lo hizo.
        $historial = $pedido->historial()->get();
        $this->assertSame(
            ['pendiente_pago', 'pagado', 'en_preparacion', 'listo', 'en_camino', 'entregado'],
            $historial->map(fn ($h) => $h->estado_nuevo->value)->all(),
        );
        $this->assertSame($this->repartidor->id, $historial->last()->user_id);
        $this->assertNull($historial[1]->user_id); // el pago simulado lo hizo "el sistema"

        $this->assertSame(1, $pedido->movimientos()->where('tipo', TipoMovimiento::Consumo)->count());
    }

    public function test_retiro_en_local_lo_entrega_la_cocina_y_no_se_reparte(): void
    {
        $pedido = $this->pedido(TipoEntrega::Retiro);
        $this->flujo->aceptar($pedido, $this->cocina);
        $this->flujo->marcarListo($pedido, $this->cocina);

        $this->expectExceptionObject(new TransicionInvalidaException('Un pedido de retiro en el local no se reparte.'));
        try {
            $this->flujo->tomar($pedido, $this->repartidor);
        } finally {
            $this->flujo->entregar($pedido, $this->cocina); // el retiro sí se entrega desde LISTO
            $this->assertSame(EstadoPedido::Entregado, $pedido->fresh()->estado);
        }
    }

    public function test_delivery_no_se_entrega_sin_pasar_por_en_camino(): void
    {
        $pedido = $this->pedido();
        $this->flujo->aceptar($pedido, $this->cocina);
        $this->flujo->marcarListo($pedido, $this->cocina);

        $this->expectException(TransicionInvalidaException::class);
        $this->flujo->entregar($pedido, $this->repartidor);
    }

    public function test_rechazar_exige_motivo_y_libera_el_stock(): void
    {
        $pedido = $this->pedido();

        try {
            $this->flujo->rechazar($pedido, $this->cocina, '  ');
            $this->fail('Debió exigir el motivo');
        } catch (PedidoException) {
            $this->assertSame(EstadoPedido::Pagado, $pedido->fresh()->estado);
        }

        $this->flujo->rechazar($pedido, $this->cocina, 'Se acabó el gas');

        $this->assertSame(EstadoPedido::Rechazado, $pedido->fresh()->estado);
        $this->assertEquals(0, $this->queso->fresh()->stock_reservado);
        $this->assertEquals(1000, $this->queso->fresh()->stock_actual); // nunca salió de la bodega
        $this->assertSame('Se acabó el gas', $pedido->historial()->get()->last()->motivo);
    }

    public function test_una_transicion_invalida_no_cambia_nada(): void
    {
        $pedido = $this->pedido(hasta: EstadoPedido::PendientePago);

        try {
            $this->flujo->aceptar($pedido, $this->cocina); // sin pagar
            $this->fail('Debió rechazar la transición');
        } catch (TransicionInvalidaException $e) {
            $this->assertStringContainsString('«Pendiente de pago» no puede pasar a «En preparación»', $e->getMessage());
        }

        $this->assertSame(EstadoPedido::PendientePago, $pedido->fresh()->estado);
        $this->assertSame(1, $pedido->historial()->count());
        $this->assertEquals(400, $this->queso->fresh()->stock_reservado); // no se consumió nada
    }

    public function test_un_pedido_no_se_procesa_dos_veces(): void
    {
        $pedido = $this->pedido();
        $copia = Pedido::find($pedido->id); // otra pantalla con el pedido aún "pagado"

        $this->flujo->aceptar($pedido, $this->cocina);

        $this->expectException(TransicionInvalidaException::class);
        try {
            $this->flujo->aceptar($copia, $this->admin); // se relee con lock: ya está en preparación
        } finally {
            $this->assertEquals(600, $this->queso->fresh()->stock_actual); // se descontó una sola vez
        }
    }

    public function test_un_repartidor_lleva_un_solo_pedido_a_la_vez(): void
    {
        $primero = $this->pedido();
        $segundo = $this->pedido();
        foreach ([$primero, $segundo] as $p) {
            $this->flujo->aceptar($p, $this->cocina);
            $this->flujo->marcarListo($p, $this->cocina);
        }

        $this->flujo->tomar($primero, $this->repartidor);

        try {
            $this->flujo->tomar($segundo, $this->repartidor);
            $this->fail('RN-09');
        } catch (PedidoException $e) {
            $this->assertStringContainsString('Ya tienes un pedido en camino', $e->getMessage());
        }

        $this->flujo->entregar($primero, $this->repartidor);
        $this->flujo->tomar($segundo, $this->repartidor); // ahora sí
        $this->assertSame(EstadoPedido::EnCamino, $segundo->fresh()->estado);
    }

    public function test_se_consume_lo_reservado_aunque_la_receta_cambie(): void
    {
        $pedido = $this->pedido(); // reservó 400 g
        $this->pizza->ingredientes()->updateExistingPivot($this->queso->id, ['cantidad' => 999]);

        $this->flujo->aceptar($pedido, $this->cocina);

        $this->assertEquals(600, $this->queso->fresh()->stock_actual);
        $this->assertEquals(0, $this->queso->fresh()->stock_reservado);
    }

    public function test_permisos_por_rol_para_cada_transicion(): void
    {
        $pagado = $this->pedido();

        $this->assertTrue(Gate::forUser($this->cocina)->allows('aceptar', $pagado));
        $this->assertTrue(Gate::forUser($this->admin)->allows('rechazar', $pagado));
        $this->assertFalse(Gate::forUser($this->repartidor)->allows('aceptar', $pagado));
        $this->assertFalse(Gate::forUser($this->cliente)->allows('aceptar', $pagado));
        $this->assertFalse(Gate::forUser($this->cocina)->allows('marcarListo', $pagado)); // aún no está en preparación

        $this->flujo->aceptar($pagado, $this->cocina);
        $this->flujo->marcarListo($pagado, $this->cocina);
        $this->assertTrue(Gate::forUser($this->repartidor)->allows('tomar', $pagado));
        $this->assertFalse(Gate::forUser($this->admin)->allows('tomar', $pagado)); // repartir es solo del repartidor

        $this->flujo->tomar($pagado, $this->repartidor);
        $otroRepartidor = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Repartidor)->create();
        $this->assertTrue(Gate::forUser($this->repartidor)->allows('entregar', $pagado));
        $this->assertFalse(Gate::forUser($otroRepartidor)->allows('entregar', $pagado)); // no es el asignado
        $this->assertFalse(Gate::forUser($this->cocina)->allows('entregar', $pagado));
    }
}
