<?php

namespace Tests\Feature;

use App\Enums\EstadoPedido;
use App\Enums\Rol;
use App\Enums\TipoEntrega;
use App\Exceptions\TransicionInvalidaException;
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
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Fase 8: la máquina de estados probada COMPLETA.
 *
 * Hay 9 estados -> 81 pares (desde, hacia). Solo 10 son válidos (EstadoPedido::siguientes()).
 * Un data provider genera los 71 restantes y cada uno debe ser rechazado por
 * FlujoPedidoService::cambiarEstado() sin dejar rastro: ni estado nuevo ni fila en el historial.
 */
class TransicionesInvalidasTest extends TestCase
{
    use RefreshDatabase;

    /** Las transiciones permitidas, escritas a mano a propósito (no se leen del enum). */
    private const VALIDAS = [
        'pendiente_pago' => ['pagado', 'expirado', 'cancelado'],
        'pagado' => ['en_preparacion', 'rechazado', 'cancelado'],
        'en_preparacion' => ['listo'],
        'listo' => ['en_camino', 'entregado'],
        'en_camino' => ['entregado'],
        'entregado' => [],
        'cancelado' => [],
        'rechazado' => [],
        'expirado' => [],
    ];

    /** @return iterable<string, array{string, string}> */
    public static function transicionesInvalidas(): iterable
    {
        foreach (EstadoPedido::cases() as $desde) {
            foreach (EstadoPedido::cases() as $hacia) {
                if (! in_array($hacia->value, self::VALIDAS[$desde->value], true)) {
                    yield "{$desde->value} -> {$hacia->value}" => [$desde->value, $hacia->value];
                }
            }
        }
    }

    public function test_el_enum_coincide_con_la_tabla_de_la_planificacion(): void
    {
        foreach (EstadoPedido::cases() as $estado) {
            $this->assertSame(
                self::VALIDAS[$estado->value],
                array_map(fn (EstadoPedido $e) => $e->value, $estado->siguientes()),
                "Transiciones desde {$estado->value}",
            );
        }

        $this->assertCount(71, iterator_to_array(self::transicionesInvalidas()));
    }

    #[DataProvider('transicionesInvalidas')]
    public function test_transicion_invalida_es_rechazada_sin_efectos(string $desde, string $hacia): void
    {
        Carbon::setTestNow('2026-12-07 13:00');
        $tenant = Tenant::factory()->create(['hora_apertura' => '08:00', 'hora_cierre' => '22:00', 'costo_envio' => 1, 'monto_minimo' => 5]);
        app(TenantManager::class)->setTenant($tenant);

        $cliente = User::factory()->deRestaurante($tenant)->create();
        $admin = User::factory()->deRestaurante($tenant)->conRol(Rol::Admin)->create();
        $producto = Producto::factory()->create(['categoria_id' => Categoria::factory()->create()->id, 'precio' => 10]);
        $pedido = app(PedidoService::class)->crear($cliente, [['producto_id' => $producto->id, 'cantidad' => 1]], TipoEntrega::Delivery, 'Calle 1');

        // Se fuerza el estado de partida directo en la base (sin pasar por el flujo).
        Pedido::whereKey($pedido->id)->update(['estado' => $desde]);
        $historialAntes = $pedido->historial()->count();

        try {
            app(FlujoPedidoService::class)->cambiarEstado($pedido->fresh(), EstadoPedido::from($hacia), $admin);
            $this->fail("Se permitió {$desde} -> {$hacia}");
        } catch (TransicionInvalidaException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->assertSame($desde, $pedido->fresh()->estado->value);
        $this->assertSame($historialAntes, $pedido->historial()->count());
        $this->assertCount(0, $cliente->fresh()->notifications);   // no se avisa un cambio que no ocurrió
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();   // aunque un caso falle, el reloj falso no pasa al siguiente test
        parent::tearDown();
    }
}
