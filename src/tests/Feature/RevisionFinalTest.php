<?php

namespace Tests\Feature;

use App\Enums\EstadoPedido;
use App\Enums\MetodoPago;
use App\Enums\Rol;
use App\Enums\TipoEntrega;
use App\Models\Categoria;
use App\Models\Ingrediente;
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
 * Revisión final: los datos de prueba se crean bien desde cero y los casos que antes
 * terminaban en error 500 ahora responden con un mensaje claro.
 */
class RevisionFinalTest extends TestCase
{
    use RefreshDatabase;

    // ===== Seeder (migrate:fresh --seed) =====

    public function test_el_seeder_deja_datos_para_todas_las_pantallas(): void
    {
        $this->seed();

        foreach (['pizzeria', 'cevicheria'] as $slug) {
            $tenant = Tenant::where('slug', $slug)->firstOrFail();
            app(TenantManager::class)->setTenant($tenant);

            // Un usuario por rol, que puede iniciar sesión.
            $this->assertSame(4, User::count());

            // Pedidos en TODOS los estados (tableros, seguimiento, historial).
            $estados = Pedido::pluck('estado')->map->value->unique()->sort()->values()->all();
            $todos = collect(EstadoPedido::cases())->map->value->sort()->values()->all();
            $this->assertSame($todos, $estados, "Estados en {$slug}");

            // Reportes de la última semana con datos.
            $reportes = app(ReporteService::class);
            $desde = CarbonImmutable::today()->subDays(6);
            $hasta = CarbonImmutable::today();
            $this->assertGreaterThan(10, $reportes->ventas($desde, $hasta)['pedidos']);
            $this->assertNotEmpty($reportes->masVendidos($desde, $hasta));
            $this->assertNotNull($reportes->tiemposPromedio($desde, $hasta)['total']['minutos']);

            // El stock nunca queda negativo ni con más reservado que existente.
            foreach (Ingrediente::all() as $ingrediente) {
                $this->assertGreaterThanOrEqual(0, $ingrediente->stockDisponible(), $ingrediente->nombre);
            }

            // El cliente tiene avisos sin leer para la campana.
            $this->assertGreaterThan(0, User::where('rol', Rol::Cliente)->first()->unreadNotifications()->count());
        }

        // La alerta de bajo stock sigue teniendo un ejemplo (el brownie de la pizzería).
        app(TenantManager::class)->setTenant(Tenant::where('slug', 'pizzeria')->first());
        $this->assertTrue(Ingrediente::bajoStock()->exists());
    }

    public function test_el_seeder_se_puede_ejecutar_dos_veces(): void
    {
        $this->seed();
        $pedidos = Pedido::withoutGlobalScopes()->count();
        $usuarios = User::withoutGlobalScopes()->count();

        $this->seed();

        $this->assertSame($pedidos, Pedido::withoutGlobalScopes()->count());
        $this->assertSame($usuarios, User::withoutGlobalScopes()->count());
    }

    // ===== Correcciones =====

    private function restauranteConPedido(): array
    {
        Carbon::setTestNow('2026-12-07 13:00');
        $tenant = Tenant::factory()->create(['slug' => 'pizzeria', 'hora_apertura' => '08:00', 'hora_cierre' => '22:00', 'costo_envio' => 1, 'monto_minimo' => 5]);
        app(TenantManager::class)->setTenant($tenant);

        $cliente = User::factory()->deRestaurante($tenant)->create();
        $vendido = Producto::factory()->create(['categoria_id' => Categoria::factory()->create()->id, 'nombre' => 'Pizza vendida', 'precio' => 8]);
        $pedido = app(PedidoService::class)->crear($cliente, [['producto_id' => $vendido->id, 'cantidad' => 1]], TipoEntrega::Retiro);
        app(FlujoPedidoService::class)->pagar($pedido, $cliente, MetodoPago::Tarjeta);

        return [$tenant, $cliente, $vendido];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_un_producto_vendido_no_se_elimina_y_avisa(): void
    {
        [$tenant, , $vendido] = $this->restauranteConPedido();
        $admin = User::factory()->deRestaurante($tenant)->conRol(Rol::Admin)->create();
        $nuevo = Producto::factory()->create(['categoria_id' => $vendido->categoria_id, 'nombre' => 'Sin ventas']);

        $this->actingAs($admin)->delete("http://pizzeria.localhost/admin/productos/{$vendido->id}")
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'ya tiene pedidos'));
        $this->assertNotNull($vendido->fresh());

        // Un producto que nunca se vendió sí se puede borrar.
        $this->actingAs($admin)->delete("http://pizzeria.localhost/admin/productos/{$nuevo->id}")
            ->assertSessionHas('status');
        $this->assertNull($nuevo->fresh());
    }

    public function test_un_cliente_con_pedidos_no_puede_eliminar_su_cuenta(): void
    {
        [, $cliente] = $this->restauranteConPedido();

        $this->actingAs($cliente)->get('http://pizzeria.localhost/profile')
            ->assertOk()->assertSee('tiene pedidos registrados')->assertDontSee('confirm-user-deletion');

        $this->actingAs($cliente)->from('http://pizzeria.localhost/profile')
            ->delete('http://pizzeria.localhost/profile', ['password' => 'password'])
            ->assertSessionHasErrorsIn('userDeletion', 'password');

        $this->assertNotNull($cliente->fresh());
        $this->assertAuthenticatedAs($cliente);
    }

    public function test_el_personal_y_el_admin_no_eliminan_su_cuenta(): void
    {
        [$tenant] = $this->restauranteConPedido();

        foreach ([Rol::Admin, Rol::Cocina, Rol::Repartidor] as $rol) {
            $usuario = User::factory()->deRestaurante($tenant)->conRol($rol)->create();

            $this->actingAs($usuario)->from('http://pizzeria.localhost/profile')
                ->delete('http://pizzeria.localhost/profile', ['password' => 'password'])
                ->assertSessionHasErrorsIn('userDeletion', 'password');

            $this->assertNotNull($usuario->fresh(), "El {$rol->value} no debe poder borrarse");
        }
    }

    public function test_un_cliente_sin_pedidos_si_puede_eliminar_su_cuenta(): void
    {
        [$tenant] = $this->restauranteConPedido();
        $nuevo = User::factory()->deRestaurante($tenant)->create();

        $this->actingAs($nuevo)->delete('http://pizzeria.localhost/profile', ['password' => 'password'])
            ->assertRedirect('/');

        $this->assertNull($nuevo->fresh());
    }
}
