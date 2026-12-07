<?php

namespace Tests\Feature;

use App\Enums\TipoMovimiento;
use App\Models\Ingrediente;
use App\Models\Tenant;
use App\Models\User;
use App\Services\InventarioService;
use App\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Reglas del stock en InventarioService (RF-13, RN-05).
 */
class InventarioServiceTest extends TestCase
{
    use RefreshDatabase;

    private InventarioService $servicio;

    private Ingrediente $queso;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $tenant = Tenant::factory()->create();
        app(TenantManager::class)->setTenant($tenant);

        $this->servicio = app(InventarioService::class);
        $this->admin = User::factory()->deRestaurante($tenant)->create();
        $this->queso = Ingrediente::factory()->create([
            'tenant_id' => $tenant->id, 'unidad' => 'g', 'stock_actual' => 1000, 'stock_reservado' => 300,
        ]);
    }

    public function test_entrada_suma_stock_y_registra_movimiento(): void
    {
        $mov = $this->servicio->registrarEntrada($this->queso, 500, $this->admin, 'Proveedor X');

        $this->assertEquals(1500, $this->queso->fresh()->stock_actual);
        $this->assertEquals(1500, $this->queso->stock_actual); // el objeto recibido también queda actualizado
        $this->assertSame(TipoMovimiento::Entrada, $mov->tipo);
        $this->assertEquals(500, $mov->cantidad);
        $this->assertSame($this->admin->id, $mov->user_id);
        $this->assertSame($this->queso->tenant_id, $mov->tenant_id);
    }

    public function test_entrada_debe_ser_positiva(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->servicio->registrarEntrada($this->queso, 0);
    }

    public function test_ajuste_registra_la_diferencia_negativa_o_positiva(): void
    {
        $merma = $this->servicio->ajustarA($this->queso, 970, $this->admin, 'Merma');
        $this->assertEquals(-30, $merma->cantidad);
        $this->assertEquals(970, $this->queso->fresh()->stock_actual);

        $sobrante = $this->servicio->ajustarA($this->queso, 1000, $this->admin, 'Recuento');
        $this->assertEquals(30, $sobrante->cantidad);
    }

    public function test_ajuste_sin_diferencia_no_registra_nada(): void
    {
        $this->assertNull($this->servicio->ajustarA($this->queso, 1000, $this->admin, 'Igual'));
        $this->assertSame(0, $this->queso->movimientos()->count());
    }

    public function test_no_puede_quedar_menos_stock_que_lo_reservado(): void
    {
        try {
            $this->servicio->ajustarA($this->queso, 200, $this->admin, 'Conteo'); // reservado = 300
            $this->fail('Debió lanzar una excepción');
        } catch (InvalidArgumentException) {
            // La transacción se deshizo: nada cambió.
            $this->assertEquals(1000, $this->queso->fresh()->stock_actual);
            $this->assertSame(0, $this->queso->movimientos()->count());
        }
    }
}
