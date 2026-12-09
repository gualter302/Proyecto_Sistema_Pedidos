<?php

namespace Tests\Feature;

use App\Enums\EstadoPedido;
use App\Models\Categoria;
use App\Models\Ingrediente;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Fase 8: el sistema completo de punta a punta, SOLO con requests HTTP (como lo usaría
 * una persona en el navegador), sin llamar a los servicios directamente:
 *
 *   1. Alguien registra su restaurante en el dominio central.
 *   2. El admin inicia sesión en su subdominio y arma el menú, el inventario y el personal.
 *   3. Un cliente ve el menú, se registra, llena el carrito, confirma y paga.
 *   4. Cocina acepta y prepara; el repartidor lo lleva y lo entrega.
 *   5. El cliente ve su pedido entregado y sus notificaciones; el stock se descontó;
 *      el admin ve la venta en los reportes.
 */
class FlujoCompletoTest extends TestCase
{
    use RefreshDatabase;

    private const SITIO = 'http://la-fonda.localhost';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-07 13:00');   // dentro del horario por defecto (08:00 a 22:00)
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuario(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_de_registrar_el_restaurante_a_entregar_un_pedido(): void
    {
        // ===== 1. Registro del restaurante (dominio central) =====
        $this->post('http://localhost/register', [
            'restaurante' => 'La Fonda',
            'name' => 'Ana Dueña',
            'email' => 'ana@lafonda.test',
            'password' => 'clave-segura-123',
            'password_confirmation' => 'clave-segura-123',
        ])->assertRedirect(self::SITIO.'/login');

        $tenant = Tenant::where('slug', 'la-fonda')->firstOrFail();
        $this->assertSame('La Fonda', $tenant->nombre);

        // ===== 2. El admin inicia sesión en SU subdominio y configura todo =====
        $this->post(self::SITIO.'/login', ['email' => 'ana@lafonda.test', 'password' => 'clave-segura-123'])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticated();

        $this->put(self::SITIO.'/admin/restaurante', [
            'nombre' => 'La Fonda', 'hora_apertura' => '08:00', 'hora_cierre' => '22:00',
            'costo_envio' => '1.00', 'monto_minimo' => '5.00',
        ])->assertSessionHasNoErrors();

        $this->post(self::SITIO.'/admin/categorias', ['nombre' => 'Platos fuertes', 'orden' => 1, 'activo' => 1])
            ->assertSessionHasNoErrors();
        $this->post(self::SITIO.'/admin/ingredientes', ['nombre' => 'Arroz', 'unidad' => 'g', 'stock_minimo' => 100, 'stock_inicial' => 1000])
            ->assertSessionHasNoErrors();

        $this->post(self::SITIO.'/admin/productos', [
            'categoria_id' => Categoria::where('nombre', 'Platos fuertes')->value('id'),
            'nombre' => 'Arroz con pollo',
            'precio' => '6.50',
            'disponible' => 1,
            'receta' => [['ingrediente_id' => Ingrediente::where('nombre', 'Arroz')->value('id'), 'cantidad' => 200]],
        ])->assertSessionHasNoErrors();

        foreach (['cocina', 'repartidor'] as $rol) {
            $this->post(self::SITIO.'/admin/personal', [
                'name' => ucfirst($rol), 'email' => "{$rol}@lafonda.test", 'rol' => $rol,
                'password' => 'clave-segura-123', 'password_confirmation' => 'clave-segura-123',
            ])->assertSessionHasNoErrors();
        }

        $this->post(self::SITIO.'/logout');
        $this->assertGuest();

        // ===== 3. El cliente ve el menú sin cuenta, se registra y pide =====
        $this->get(self::SITIO.'/menu')->assertOk()->assertSee('Arroz con pollo')->assertSee('$6.50');

        $this->post(self::SITIO.'/register', [
            'name' => 'Luis Cliente', 'email' => 'luis@correo.test',
            'password' => 'clave-segura-123', 'password_confirmation' => 'clave-segura-123',
        ])->assertRedirect('/dashboard');
        $cliente = $this->usuario('luis@correo.test');
        $this->assertSame($tenant->id, $cliente->tenant_id);   // queda como cliente de La Fonda

        $producto = Producto::where('nombre', 'Arroz con pollo')->firstOrFail();
        $this->post(self::SITIO."/carrito/{$producto->id}", ['cantidad' => 2])->assertSessionHasNoErrors();
        $this->post(self::SITIO.'/pedidos', ['tipo_entrega' => 'delivery', 'direccion' => 'Av. Principal 123'])
            ->assertSessionHasNoErrors();

        $pedido = Pedido::firstOrFail();
        $this->assertSame(EstadoPedido::PendientePago, $pedido->estado);
        $this->assertSame('14.00', $pedido->total);                       // 2 x 6.50 + 1.00 de envío
        $this->assertEquals(400, Ingrediente::where('nombre', 'Arroz')->value('stock_reservado'));

        $this->post(self::SITIO."/pedidos/{$pedido->id}/pagar", ['metodo' => 'tarjeta'])
            ->assertRedirect(route('pedidos.show', $pedido));
        $this->assertSame(EstadoPedido::Pagado, $pedido->fresh()->estado);

        // ===== 4. Cocina y reparto =====
        $cocina = $this->usuario('cocina@lafonda.test');
        $this->actingAs($cocina)->get(self::SITIO.'/gestion/pedidos')->assertOk()->assertSee($pedido->numero());
        $this->actingAs($cocina)->post(self::SITIO."/pedidos/{$pedido->id}/aceptar")->assertSessionHas('status');
        $this->actingAs($cocina)->post(self::SITIO."/pedidos/{$pedido->id}/listo")->assertSessionHas('status');

        $repartidor = $this->usuario('repartidor@lafonda.test');
        $this->actingAs($repartidor)->post(self::SITIO."/pedidos/{$pedido->id}/tomar")->assertSessionHas('status');
        $this->actingAs($repartidor)->post(self::SITIO."/pedidos/{$pedido->id}/entregar")->assertSessionHas('status');

        // ===== 5. Resultado =====
        $pedido->refresh();
        $this->assertSame(EstadoPedido::Entregado, $pedido->estado);
        $this->assertSame($repartidor->id, $pedido->repartidor_id);
        $this->assertSame(
            ['pendiente_pago', 'pagado', 'en_preparacion', 'listo', 'en_camino', 'entregado'],
            $pedido->historial->map(fn ($h) => $h->estado_nuevo->value)->all(),
        );

        // El stock reservado se convirtió en consumo real.
        $arroz = Ingrediente::where('nombre', 'Arroz')->firstOrFail();
        $this->assertEquals(600, $arroz->stock_actual);
        $this->assertEquals(0, $arroz->stock_reservado);

        // El cliente ve el pedido entregado y recibió un aviso por cada paso del personal.
        $this->actingAs($cliente)->get(self::SITIO."/pedidos/{$pedido->id}")->assertOk()->assertSee('Entregado');
        $this->assertSame(4, $cliente->fresh()->unreadNotifications()->count());

        // El admin ve la venta en los reportes.
        $this->actingAs($this->usuario('ana@lafonda.test'))
            ->get(self::SITIO.'/admin/reportes')
            ->assertOk()->assertSee('$14.00')->assertSee('Arroz con pollo');
    }
}
