<?php

namespace Tests\Feature;

use App\Enums\EstadoPedido;
use App\Enums\MetodoPago;
use App\Enums\TipoEntrega;
use App\Enums\TipoMovimiento;
use App\Models\Categoria;
use App\Models\Ingrediente;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use App\Services\FlujoPedidoService;
use App\Services\PedidoService;
use App\Tenancy\TenantManager;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Paso 5.2: comando programado pedidos:expirar (RF-31, RF-34, RN-06).
 */
class ExpirarPedidosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-07 13:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Un restaurante con un producto que reserva 100 g de su ingrediente; devuelve [tenant, cliente, producto, ingrediente]. */
    private function restaurante(string $slug): array
    {
        $tenant = Tenant::factory()->create(['slug' => $slug, 'hora_apertura' => '10:00', 'hora_cierre' => '22:00']);
        $cliente = User::factory()->deRestaurante($tenant)->create();
        $categoria = Categoria::factory()->create(['tenant_id' => $tenant->id, 'activo' => true]);
        $producto = Producto::factory()->create(['tenant_id' => $tenant->id, 'categoria_id' => $categoria->id, 'precio' => 5]);
        $ingrediente = Ingrediente::factory()->create(['tenant_id' => $tenant->id, 'stock_actual' => 1000, 'stock_reservado' => 0]);
        $producto->ingredientes()->attach($ingrediente->id, ['cantidad' => 100]);

        return [$tenant, $cliente, $producto, $ingrediente];
    }

    private function pedido(array $restaurante): Pedido
    {
        [$tenant, $cliente, $producto] = $restaurante;
        app(TenantManager::class)->setTenant($tenant);
        $pedido = app(PedidoService::class)->crear($cliente, [['producto_id' => $producto->id, 'cantidad' => 1]], TipoEntrega::Retiro);
        app(TenantManager::class)->setTenant(null);

        return $pedido;
    }

    public function test_expira_los_vencidos_de_todos_los_restaurantes_y_libera_stock(): void
    {
        $pizzeria = $this->restaurante('pizzeria');
        $cevicheria = $this->restaurante('cevicheria');
        $a = $this->pedido($pizzeria);
        $b = $this->pedido($cevicheria);

        Carbon::setTestNow(now()->addMinutes(16));

        $this->artisan('pedidos:expirar')
            ->expectsOutputToContain('Pedidos expirados: 2')
            ->assertSuccessful();

        foreach ([[$a, $pizzeria[3]], [$b, $cevicheria[3]]] as [$pedido, $ingrediente]) {
            $pedido = Pedido::withoutGlobalScopes()->find($pedido->id);
            $this->assertSame(EstadoPedido::Expirado, $pedido->estado);
            $this->assertEquals(0, $ingrediente->fresh()->stock_reservado);

            $ultimo = $pedido->historial()->withoutGlobalScopes()->get()->last();
            $this->assertNull($ultimo->user_id);                       // lo hizo el sistema
            $this->assertSame('Sin pago dentro del plazo', $ultimo->motivo);
            $this->assertSame($pedido->tenant_id, $ultimo->tenant_id); // sin subdominio, igual queda en su restaurante

            $liberacion = $pedido->movimientos()->withoutGlobalScopes()->where('tipo', TipoMovimiento::Liberacion)->sole();
            $this->assertSame($pedido->tenant_id, $liberacion->tenant_id);
        }
    }

    public function test_no_toca_pedidos_dentro_del_plazo_ni_pagados(): void
    {
        $pizzeria = $this->restaurante('pizzeria');
        $pagado = $this->pedido($pizzeria);
        app(TenantManager::class)->setTenant($pizzeria[0]);
        app(FlujoPedidoService::class)->pagar($pagado, $pizzeria[1], MetodoPago::Tarjeta);
        app(TenantManager::class)->setTenant(null);

        Carbon::setTestNow(now()->addMinutes(10));
        $reciente = $this->pedido($pizzeria);    // creado hace 0 min
        Carbon::setTestNow(now()->addMinutes(10)); // el pagado tiene 20 min, el reciente 10

        $this->artisan('pedidos:expirar')->expectsOutputToContain('Pedidos expirados: 0')->assertSuccessful();

        $this->assertSame(EstadoPedido::Pagado, Pedido::withoutGlobalScopes()->find($pagado->id)->estado);
        $this->assertSame(EstadoPedido::PendientePago, Pedido::withoutGlobalScopes()->find($reciente->id)->estado);
    }

    public function test_correrlo_dos_veces_no_libera_dos_veces(): void
    {
        $pizzeria = $this->restaurante('pizzeria');
        $this->pedido($pizzeria);
        $this->pedido($pizzeria); // 200 g reservados

        Carbon::setTestNow(now()->addMinutes(16));
        $this->artisan('pedidos:expirar')->assertSuccessful();
        $this->artisan('pedidos:expirar')->expectsOutputToContain('Pedidos expirados: 0');

        $this->assertEquals(0, $pizzeria[3]->fresh()->stock_reservado);
        $this->assertEquals(1000, $pizzeria[3]->fresh()->stock_actual);
    }

    public function test_esta_programado_cada_minuto(): void
    {
        $evento = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command, 'pedidos:expirar'));

        $this->assertNotNull($evento, 'pedidos:expirar no está en el scheduler');
        $this->assertSame('* * * * *', $evento->expression);
        $this->assertTrue($evento->withoutOverlapping);
    }
}
