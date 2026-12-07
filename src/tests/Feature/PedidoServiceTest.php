<?php

namespace Tests\Feature;

use App\Enums\EstadoPedido;
use App\Enums\TipoEntrega;
use App\Enums\TipoMovimiento;
use App\Exceptions\PedidoException;
use App\Models\Categoria;
use App\Models\DetallePedido;
use App\Models\Ingrediente;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PedidoService;
use App\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Fase 3: creación de pedidos (RF-16 a RF-20, RN-02 a RN-05, RN-10).
 */
class PedidoServiceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $pizzeria;

    private User $cliente;

    private PedidoService $servicio;

    private Ingrediente $masa;

    private Ingrediente $queso;

    private Producto $margarita;   // 1 masa + 200 g queso, $8.50

    private Producto $gaseosa;     // sin receta, $1.25

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-06 13:00'); // dentro del horario 10:00 - 22:00

        $this->pizzeria = Tenant::factory()->create([
            'slug' => 'pizzeria', 'hora_apertura' => '10:00', 'hora_cierre' => '22:00',
            'costo_envio' => 1.50, 'monto_minimo' => 10.00,
        ]);
        app(TenantManager::class)->setTenant($this->pizzeria);

        $this->cliente = User::factory()->deRestaurante($this->pizzeria)->create();
        $this->servicio = app(PedidoService::class);

        $this->masa = Ingrediente::factory()->create(['nombre' => 'Masa', 'unidad' => 'u', 'stock_actual' => 10, 'stock_reservado' => 0]);
        $this->queso = Ingrediente::factory()->create(['nombre' => 'Queso', 'unidad' => 'g', 'stock_actual' => 1000, 'stock_reservado' => 0]);

        $categoria = Categoria::factory()->create(['activo' => true]);
        $this->margarita = Producto::factory()->create(['categoria_id' => $categoria->id, 'nombre' => 'Pizza Margarita', 'precio' => 8.50]);
        $this->margarita->ingredientes()->attach([$this->masa->id => ['cantidad' => 1], $this->queso->id => ['cantidad' => 200]]);
        $this->gaseosa = Producto::factory()->create(['categoria_id' => $categoria->id, 'nombre' => 'Gaseosa', 'precio' => 1.25]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function crear(array $lineas, TipoEntrega $tipo = TipoEntrega::Retiro, ?string $direccion = null): Pedido
    {
        return $this->servicio->crear($this->cliente, $lineas, $tipo, $direccion);
    }

    private function esperarError(string $mensaje, callable $accion): void
    {
        try {
            $accion();
            $this->fail('Debió lanzar PedidoException');
        } catch (PedidoException $e) {
            $this->assertStringContainsString($mensaje, $e->getMessage());
        }
    }

    public function test_crea_pedido_con_detalles_totales_y_estado_inicial(): void
    {
        $pedido = $this->crear([
            ['producto_id' => $this->margarita->id, 'cantidad' => 2, 'notas' => 'Sin orégano'],
            ['producto_id' => $this->gaseosa->id, 'cantidad' => 3],
        ], TipoEntrega::Delivery, 'Av. Principal 123');

        $this->assertSame(EstadoPedido::PendientePago, $pedido->estado);
        $this->assertSame($this->pizzeria->id, $pedido->tenant_id);
        $this->assertSame($this->cliente->id, $pedido->cliente_id);
        $this->assertSame('20.75', $pedido->subtotal);   // 2 × 8.50 + 3 × 1.25
        $this->assertSame('1.50', $pedido->costo_envio);
        $this->assertSame('22.25', $pedido->total);
        $this->assertTrue($pedido->expira_en->equalTo(now()->addMinutes(15)));

        $this->assertCount(2, $pedido->detalles);
        $linea = $pedido->detalles->firstWhere('producto_id', $this->margarita->id);
        $this->assertSame('Sin orégano', $linea->notas);
        $this->assertSame('17.00', $linea->subtotal);
        $this->assertSame($this->pizzeria->id, $linea->tenant_id);
    }

    public function test_retiro_no_paga_envio_ni_exige_minimo(): void
    {
        $pedido = $this->crear([['producto_id' => $this->gaseosa->id, 'cantidad' => 1]], TipoEntrega::Retiro, 'ignorada');

        $this->assertSame('0.00', $pedido->costo_envio);
        $this->assertSame('1.25', $pedido->total);
        $this->assertNull($pedido->direccion);
    }

    public function test_delivery_exige_direccion_y_monto_minimo(): void
    {
        $this->esperarError('dirección', fn () => $this->crear([['producto_id' => $this->margarita->id, 'cantidad' => 2]], TipoEntrega::Delivery));
        $this->esperarError('mínimo para delivery es $10.00', fn () => $this->crear([['producto_id' => $this->margarita->id, 'cantidad' => 1]], TipoEntrega::Delivery, 'Calle 1'));

        $this->assertSame(0, Pedido::count());
    }

    public function test_reserva_el_stock_y_registra_movimientos(): void
    {
        $pedido = $this->crear([['producto_id' => $this->margarita->id, 'cantidad' => 3]]);

        $this->assertEquals(3, $this->masa->fresh()->stock_reservado);
        $this->assertEquals(600, $this->queso->fresh()->stock_reservado);
        $this->assertEquals(10, $this->masa->fresh()->stock_actual); // reservar NO descuenta

        $movimientos = $pedido->movimientos;
        $this->assertCount(2, $movimientos);
        $this->assertTrue($movimientos->every(fn ($m) => $m->tipo === TipoMovimiento::Reserva));
        $this->assertEquals(600, $movimientos->firstWhere('ingrediente_id', $this->queso->id)->cantidad);
        // El menú ya refleja la reserva: quedan 400 g de queso libres = 2 pizzas (la masa alcanzaría para 7).
        $this->assertEquals(2, $this->margarita->fresh()->porcionesDisponibles());
    }

    public function test_sin_stock_no_crea_nada_e_informa_el_producto(): void
    {
        // Queso alcanza para 5 pizzas; se piden 6.
        $this->esperarError('No hay stock suficiente para: Pizza Margarita', fn () => $this->crear([
            ['producto_id' => $this->margarita->id, 'cantidad' => 6],
            ['producto_id' => $this->gaseosa->id, 'cantidad' => 1],
        ]));

        // La transacción se deshizo: ni pedido, ni detalles, ni reservas.
        $this->assertSame(0, Pedido::count());
        $this->assertSame(0, DetallePedido::count());
        $this->assertEquals(0, $this->masa->fresh()->stock_reservado);
        $this->assertEquals(0, $this->queso->fresh()->stock_reservado);
    }

    public function test_lo_reservado_por_otro_pedido_no_esta_disponible(): void
    {
        $this->crear([['producto_id' => $this->margarita->id, 'cantidad' => 4]]); // quedan 200 g de queso libres

        $this->esperarError('Pizza Margarita', fn () => $this->crear([['producto_id' => $this->margarita->id, 'cantidad' => 2]]));
        $this->crear([['producto_id' => $this->margarita->id, 'cantidad' => 1]]); // la última sí entra

        $this->assertEquals(1000, $this->queso->fresh()->stock_reservado);
    }

    public function test_la_misma_receta_en_varias_lineas_se_suma(): void
    {
        // Dos líneas de Margarita (notas distintas) = 3 pizzas = 600 g de queso.
        $this->crear([
            ['producto_id' => $this->margarita->id, 'cantidad' => 2, 'notas' => 'Bien cocida'],
            ['producto_id' => $this->margarita->id, 'cantidad' => 1],
        ]);

        $this->assertEquals(600, $this->queso->fresh()->stock_reservado);
    }

    public function test_fuera_de_horario_no_se_aceptan_pedidos(): void
    {
        Carbon::setTestNow('2026-12-06 23:30');

        $this->esperarError('cerrado', fn () => $this->crear([['producto_id' => $this->gaseosa->id, 'cantidad' => 1]]));
    }

    public function test_el_precio_queda_copiado_en_el_detalle(): void
    {
        $pedido = $this->crear([['producto_id' => $this->margarita->id, 'cantidad' => 1]]);

        $this->margarita->update(['precio' => 12.00, 'nombre' => 'Margarita Especial']);

        $linea = $pedido->detalles()->first();
        $this->assertSame('8.50', $linea->precio_unitario);
        $this->assertSame('Pizza Margarita', $linea->nombre_producto);
        $this->assertSame('8.50', $pedido->fresh()->total);
    }

    public function test_productos_no_disponibles_o_de_otro_restaurante_son_rechazados(): void
    {
        $pausado = Producto::factory()->create(['categoria_id' => $this->margarita->categoria_id, 'disponible' => false]);
        $this->esperarError('ya no está disponible', fn () => $this->crear([['producto_id' => $pausado->id, 'cantidad' => 1]]));

        $inactiva = Categoria::factory()->create(['activo' => false]);
        $deInactiva = Producto::factory()->create(['categoria_id' => $inactiva->id]);
        $this->esperarError('ya no está disponible', fn () => $this->crear([['producto_id' => $deInactiva->id, 'cantidad' => 1]]));

        $otro = Tenant::factory()->create(['slug' => 'cevicheria']);
        $ajeno = Producto::factory()->create(['tenant_id' => $otro->id]);
        $this->esperarError('ya no está disponible', fn () => $this->crear([['producto_id' => $ajeno->id, 'cantidad' => 1]]));
    }

    public function test_un_cliente_de_otro_restaurante_no_puede_pedir_aqui(): void
    {
        $ajeno = User::factory()->deRestaurante(Tenant::factory()->create())->create();

        $this->esperarError('no pertenece', fn () => $this->servicio->crear($ajeno, [['producto_id' => $this->gaseosa->id, 'cantidad' => 1]], TipoEntrega::Retiro));
    }
}
