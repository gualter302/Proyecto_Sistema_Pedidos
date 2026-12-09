<?php

namespace Tests\Feature;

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
use App\Services\ReporteService;
use App\Tenancy\TenantManager;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Paso 7.2: reportes del administrador (RF-42 ventas, RF-43 más vendidos, RF-44 tiempos).
 *
 * Escenario (pizzería, Pizza $8.50, Cola $1.50, envío $1.00):
 *   06/12 12:00  C: retiro, 1 pizza + 1 cola, pagado                -> venta $10.00
 *   07/12 13:00  A: delivery, 2 pizzas, recorre todo el flujo        -> venta $18.00
 *                B: retiro, 1 pizza, pagado y cancelado             -> no cuenta
 *                D: pendiente que expira                            -> no cuenta
 *   + un pedido de la cevichería, que nunca debe aparecer.
 */
class ReportesTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $pizzeria;

    private User $admin;

    private User $cocina;

    private User $repartidor;

    private User $cliente;

    private Producto $pizza;

    private Producto $cola;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pizzeria = Tenant::factory()->create(['slug' => 'pizzeria', 'hora_apertura' => '08:00', 'hora_cierre' => '22:00', 'monto_minimo' => 5, 'costo_envio' => 1]);
        app(TenantManager::class)->setTenant($this->pizzeria);

        $this->admin = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Admin)->create();
        $this->cocina = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Cocina)->create();
        $this->repartidor = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Repartidor)->create();
        $this->cliente = User::factory()->deRestaurante($this->pizzeria)->create();

        $categoria = Categoria::factory()->create(['activo' => true]);
        $this->pizza = Producto::factory()->create(['categoria_id' => $categoria->id, 'nombre' => 'Pizza Margarita', 'precio' => 8.50]);
        $this->cola = Producto::factory()->create(['categoria_id' => $categoria->id, 'nombre' => 'Cola', 'precio' => 1.50]);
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

    private function pedido(array $lineas, TipoEntrega $tipo = TipoEntrega::Retiro): Pedido
    {
        return app(PedidoService::class)->crear($this->cliente, $lineas, $tipo, 'Calle 1');
    }

    private function enHora(string $momento): void
    {
        Carbon::setTestNow($momento);
    }

    private function armarEscenario(): void
    {
        // C — día anterior.
        $this->enHora('2026-12-06 12:00');
        $c = $this->pedido([['producto_id' => $this->pizza->id, 'cantidad' => 1], ['producto_id' => $this->cola->id, 'cantidad' => 1]]);
        $this->flujo()->pagar($c, $this->cliente, MetodoPago::Tarjeta);

        // A — flujo completo con tiempos conocidos.
        $this->enHora('2026-12-07 13:00');
        $a = $this->pedido([['producto_id' => $this->pizza->id, 'cantidad' => 2]], TipoEntrega::Delivery);
        $this->flujo()->pagar($a, $this->cliente, MetodoPago::Tarjeta);

        // B y D se crean a la misma hora.
        $b = $this->pedido([['producto_id' => $this->pizza->id, 'cantidad' => 1]]);
        $this->flujo()->pagar($b, $this->cliente, MetodoPago::Transferencia);
        $this->flujo()->cancelar($b, $this->cliente);
        $d = $this->pedido([['producto_id' => $this->cola->id, 'cantidad' => 4]]);

        $this->enHora('2026-12-07 13:10');
        $this->flujo()->aceptar($a, $this->cocina);          // espera en cocina: 10 min
        $this->enHora('2026-12-07 13:20');
        $this->flujo()->expirar($d);                         // venció el plazo de 15 min
        $this->enHora('2026-12-07 13:30');
        $this->flujo()->marcarListo($a, $this->cocina);      // preparación: 20 min
        $this->enHora('2026-12-07 13:35');
        $this->flujo()->tomar($a, $this->repartidor);        // espera del repartidor: 5 min
        $this->enHora('2026-12-07 13:55');
        $this->flujo()->entregar($a, $this->repartidor);     // reparto: 20 min

        // Un pedido de OTRO restaurante, el mismo día.
        $cevicheria = Tenant::factory()->create(['slug' => 'cevicheria', 'hora_apertura' => '08:00', 'hora_cierre' => '22:00']);
        app(TenantManager::class)->setTenant($cevicheria);
        $ceviche = Producto::factory()->create(['categoria_id' => Categoria::factory()->create()->id, 'precio' => 100]);
        $otro = User::factory()->deRestaurante($cevicheria)->create();
        $pedidoAjeno = app(PedidoService::class)->crear($otro, [['producto_id' => $ceviche->id, 'cantidad' => 1]], TipoEntrega::Retiro);
        $this->flujo()->pagar($pedidoAjeno, $otro, MetodoPago::Tarjeta);
        app(TenantManager::class)->setTenant($this->pizzeria);

        $this->enHora('2026-12-07 18:00');
    }

    private function servicio(): ReporteService
    {
        return app(ReporteService::class);
    }

    public function test_ventas_por_rango(): void
    {
        $this->armarEscenario();

        $ventas = $this->servicio()->ventas(CarbonImmutable::parse('2026-12-06'), CarbonImmutable::parse('2026-12-07'));

        $this->assertSame(2, $ventas['pedidos']);
        $this->assertSame('28.00', $ventas['total']);
        $this->assertSame('14.00', $ventas['ticket_promedio']);
        $this->assertSame(['cancelado' => 1, 'rechazado' => 0, 'expirado' => 1], $ventas['no_concretados']);
        $this->assertSame([
            ['fecha' => '2026-12-06', 'pedidos' => 1, 'total' => '10.00'],
            ['fecha' => '2026-12-07', 'pedidos' => 1, 'total' => '18.00'],
        ], $ventas['por_dia']->all());

        // Solo el 07/12.
        $soloHoy = $this->servicio()->ventas(CarbonImmutable::parse('2026-12-07'), CarbonImmutable::parse('2026-12-07'));
        $this->assertSame('18.00', $soloHoy['total']);
        $this->assertSame('delivery', $soloHoy['por_tipo'][0]['tipo_entrega']);
    }

    public function test_productos_mas_vendidos(): void
    {
        $this->armarEscenario();

        $top = $this->servicio()->masVendidos(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-07'));

        // Pizza: 1 (C) + 2 (A) = 3; la del pedido cancelado y las colas del expirado no cuentan.
        $this->assertSame([
            ['producto_id' => $this->pizza->id, 'nombre' => 'Pizza Margarita', 'unidades' => 3, 'ingresos' => '25.50'],
            ['producto_id' => $this->cola->id, 'nombre' => 'Cola', 'unidades' => 1, 'ingresos' => '1.50'],
        ], $top->all());
    }

    public function test_tiempos_promedio_por_etapa(): void
    {
        $this->armarEscenario();

        $tiempos = $this->servicio()->tiemposPromedio(CarbonImmutable::parse('2026-12-07'), CarbonImmutable::parse('2026-12-07'));

        $this->assertEquals(10.0, $tiempos['espera_cocina']['minutos']);
        $this->assertEquals(20.0, $tiempos['preparacion']['minutos']);
        $this->assertEquals(5.0, $tiempos['espera_repartidor']['minutos']);
        $this->assertEquals(20.0, $tiempos['reparto']['minutos']);
        $this->assertEquals(55.0, $tiempos['total']['minutos']);
        $this->assertSame(1, $tiempos['total']['pedidos']);
    }

    public function test_sin_datos_los_reportes_quedan_en_cero(): void
    {
        $rango = [CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30')];

        $this->assertSame('0.00', $this->servicio()->ventas(...$rango)['total']);
        $this->assertTrue($this->servicio()->masVendidos(...$rango)->isEmpty());
        $this->assertNull($this->servicio()->tiemposPromedio(...$rango)['total']['minutos']);
    }

    public function test_el_admin_ve_la_pagina_de_reportes(): void
    {
        $this->armarEscenario();

        $this->actingAs($this->admin)
            ->get('http://pizzeria.localhost/admin/reportes?desde=2026-12-06&hasta=2026-12-07')
            ->assertOk()
            ->assertSee('$28.00')
            ->assertSee('Pizza Margarita')
            ->assertSee('55 min');

        // Sin fechas: últimos 7 días (hoy es 07/12).
        $this->actingAs($this->admin)->get('http://pizzeria.localhost/admin/reportes')
            ->assertOk()->assertSee('$28.00');
    }

    public function test_solo_el_admin_ve_los_reportes(): void
    {
        $this->actingAs($this->cocina)->get('http://pizzeria.localhost/admin/reportes')->assertForbidden();
    }

    public function test_el_rango_se_valida(): void
    {
        $this->actingAs($this->admin)
            ->from('http://pizzeria.localhost/admin/reportes')
            ->get('http://pizzeria.localhost/admin/reportes?desde=2026-12-07&hasta=2026-12-01')
            ->assertSessionHasErrors('hasta');

        $this->actingAs($this->admin)
            ->get('http://pizzeria.localhost/admin/reportes?desde=2024-01-01&hasta=2026-12-07')
            ->assertSessionHasErrors('desde');

        $this->actingAs($this->admin)
            ->get('http://pizzeria.localhost/admin/reportes?desde=ayer')
            ->assertSessionHasErrors('desde');
    }

    public function test_reportes_por_la_api_solo_para_el_admin(): void
    {
        $this->armarEscenario();

        $this->withToken($this->admin->createToken('t')->plainTextToken)
            ->getJson('http://pizzeria.localhost/api/reportes?desde=2026-12-06&hasta=2026-12-07')
            ->assertOk()
            ->assertJsonPath('ventas.total', '28.00')
            ->assertJsonPath('mas_vendidos.0.unidades', 3)
            ->assertJsonPath('tiempos_promedio.total.minutos', 55);

        $this->app['auth']->forgetGuards();
        $this->withToken($this->cocina->createToken('t')->plainTextToken)
            ->getJson('http://pizzeria.localhost/api/reportes')
            ->assertForbidden();
    }
}
