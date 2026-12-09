<?php

namespace Tests\Feature;

use App\Enums\EstadoPedido;
use App\Enums\Rol;
use App\Models\Categoria;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Paso 7.1: API REST con Laravel Sanctum (RF-40, RF-41).
 *
 * Se usan tokens REALES (login -> Bearer), no Sanctum::actingAs(), para probar también
 * el aislamiento por restaurante del token.
 */
class ApiTest extends TestCase
{
    use RefreshDatabase;

    private const PIZZERIA = 'http://pizzeria.localhost/api';

    private Tenant $pizzeria;

    private Tenant $cevicheria;

    private User $cliente;

    private User $cocina;

    private User $repartidor;

    private Producto $pizza;

    private Producto $ceviche;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-07 13:00');

        $this->cevicheria = Tenant::factory()->create(['slug' => 'cevicheria', 'hora_apertura' => '10:00', 'hora_cierre' => '22:00']);
        app(TenantManager::class)->setTenant($this->cevicheria);
        $this->ceviche = Producto::factory()->create(['categoria_id' => Categoria::factory()->create(['activo' => true])->id, 'nombre' => 'Ceviche mixto']);

        $this->pizzeria = Tenant::factory()->create(['slug' => 'pizzeria', 'hora_apertura' => '10:00', 'hora_cierre' => '22:00', 'monto_minimo' => 5, 'costo_envio' => 1]);
        app(TenantManager::class)->setTenant($this->pizzeria);

        $this->cliente = User::factory()->deRestaurante($this->pizzeria)->create(['email' => 'cliente@pizzeria.test']);
        $this->cocina = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Cocina)->create();
        $this->repartidor = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Repartidor)->create();
        $this->pizza = Producto::factory()->create(['categoria_id' => Categoria::factory()->create(['activo' => true, 'nombre' => 'Pizzas'])->id, 'nombre' => 'Pizza Margarita', 'precio' => 8.50]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Hace un request con el token del usuario. forgetGuards: cada request autentica de cero. */
    private function api(User|string $quien, string $metodo, string $ruta, array $datos = []): TestResponse
    {
        $token = $quien instanceof User ? $quien->createToken('test')->plainTextToken : $quien;
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->json($metodo, self::PIZZERIA.$ruta, $datos);
    }

    private function crearPedido(string $tipo = 'delivery'): int
    {
        return $this->api($this->cliente, 'POST', '/pedidos', [
            'tipo_entrega' => $tipo,
            'direccion' => 'Calle 1',
            'items' => [['producto_id' => $this->pizza->id, 'cantidad' => 1]],
        ])->assertCreated()->json('data.id');
    }

    // ===== Menú y autenticación (RF-40) =====

    public function test_el_menu_es_publico_y_solo_del_restaurante(): void
    {
        $this->getJson(self::PIZZERIA.'/menu')
            ->assertOk()
            ->assertJsonPath('restaurante.nombre', $this->pizzeria->nombre)
            ->assertJsonPath('categorias.0.productos.0.nombre', 'Pizza Margarita')
            ->assertJsonMissing(['nombre' => 'Ceviche mixto'])
            ->assertJsonMissingPath('categorias.0.productos.0.tenant_id');
    }

    public function test_en_el_dominio_central_no_hay_api(): void
    {
        $this->getJson('http://localhost/api/menu')->assertNotFound();
    }

    public function test_login_entrega_un_token_que_sirve_para_identificarse(): void
    {
        $token = $this->postJson(self::PIZZERIA.'/login', ['email' => 'cliente@pizzeria.test', 'password' => 'password', 'dispositivo' => 'celular'])
            ->assertCreated()
            ->assertJsonPath('usuario.rol', 'cliente')
            ->assertJsonMissingPath('usuario.password')
            ->json('token');

        $this->api($token, 'GET', '/yo')->assertOk()->assertJsonPath('data.email', 'cliente@pizzeria.test');
        $this->assertSame('celular', $this->cliente->tokens()->first()->name);
    }

    public function test_login_rechaza_credenciales_malas_otro_restaurante_e_inactivos(): void
    {
        $this->postJson(self::PIZZERIA.'/login', ['email' => 'cliente@pizzeria.test', 'password' => 'mala'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        $deCevicheria = User::factory()->deRestaurante($this->cevicheria)->create(['email' => 'otro@cevicheria.test']);
        $this->postJson(self::PIZZERIA.'/login', ['email' => $deCevicheria->email, 'password' => 'password'])
            ->assertUnprocessable();

        $this->cliente->update(['activo' => false]);
        $this->postJson(self::PIZZERIA.'/login', ['email' => 'cliente@pizzeria.test', 'password' => 'password'])
            ->assertUnprocessable();
    }

    public function test_login_limita_los_intentos(): void
    {
        foreach (range(1, 5) as $i) {
            $this->postJson(self::PIZZERIA.'/login', ['email' => 'cliente@pizzeria.test', 'password' => 'mala'])->assertUnprocessable();
        }

        $this->postJson(self::PIZZERIA.'/login', ['email' => 'cliente@pizzeria.test', 'password' => 'mala'])->assertStatus(429);
    }

    public function test_sin_token_no_hay_acceso(): void
    {
        $this->getJson(self::PIZZERIA.'/pedidos')->assertUnauthorized();
    }

    public function test_un_token_no_sirve_en_otro_restaurante(): void
    {
        $token = $this->cliente->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('http://cevicheria.localhost/api/yo')->assertForbidden();
    }

    public function test_el_token_de_un_usuario_desactivado_deja_de_servir(): void
    {
        $token = $this->cocina->createToken('test')->plainTextToken;
        $this->cocina->update(['activo' => false]);

        $this->api($token, 'GET', '/pedidos')->assertForbidden();
    }

    public function test_logout_revoca_el_token(): void
    {
        $token = $this->cliente->createToken('test')->plainTextToken;

        $this->api($token, 'POST', '/logout')->assertOk();
        $this->api($token, 'GET', '/yo')->assertUnauthorized();
    }

    // ===== Pedidos (RF-41) =====

    public function test_el_cliente_crea_un_pedido_por_la_api(): void
    {
        $this->api($this->cliente, 'POST', '/pedidos', [
            'tipo_entrega' => 'delivery',
            'direccion' => 'Calle 1',
            'items' => [['producto_id' => $this->pizza->id, 'cantidad' => 2]],
        ])
            ->assertCreated()
            ->assertJsonPath('data.estado', EstadoPedido::PendientePago->value)
            ->assertJsonPath('data.total', '18.00')                // 2 x 8.50 + 1.00 de envío
            ->assertJsonPath('data.detalles.0.nombre', 'Pizza Margarita');

        $this->assertSame(1, Pedido::count());
    }

    public function test_crear_pedido_valida_formato_y_reglas_del_negocio(): void
    {
        // Producto de OTRO restaurante: no existe para la pizzería.
        $this->api($this->cliente, 'POST', '/pedidos', [
            'tipo_entrega' => 'retiro',
            'items' => [['producto_id' => $this->ceviche->id, 'cantidad' => 1]],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.0.producto_id');

        // Delivery sin dirección.
        $this->api($this->cliente, 'POST', '/pedidos', [
            'tipo_entrega' => 'delivery',
            'items' => [['producto_id' => $this->pizza->id, 'cantidad' => 1]],
        ])->assertUnprocessable()->assertJsonValidationErrors('direccion');

        // Regla del negocio (PedidoService): fuera de horario -> 422 con el mensaje.
        Carbon::setTestNow('2026-12-07 23:30');
        $this->api($this->cliente, 'POST', '/pedidos', [
            'tipo_entrega' => 'retiro',
            'items' => [['producto_id' => $this->pizza->id, 'cantidad' => 1]],
        ])->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'cerrado'));
    }

    public function test_el_personal_no_crea_pedidos(): void
    {
        $this->api($this->cocina, 'POST', '/pedidos', [
            'tipo_entrega' => 'retiro',
            'items' => [['producto_id' => $this->pizza->id, 'cantidad' => 1]],
        ])->assertForbidden();
    }

    public function test_cada_cliente_ve_solo_sus_pedidos(): void
    {
        $id = $this->crearPedido();
        $otro = User::factory()->deRestaurante($this->pizzeria)->create();

        $this->api($this->cliente, 'GET', '/pedidos')->assertOk()->assertJsonCount(1, 'data');
        $this->api($otro, 'GET', '/pedidos')->assertOk()->assertJsonCount(0, 'data');
        $this->api($otro, 'GET', "/pedidos/{$id}")->assertForbidden();
        $this->api($this->cocina, 'GET', "/pedidos/{$id}")->assertOk()->assertJsonPath('data.historial.0.estado', 'pendiente_pago');
    }

    public function test_un_pedido_de_otro_restaurante_no_existe(): void
    {
        app(TenantManager::class)->setTenant($this->cevicheria);
        $ajeno = app(\App\Services\PedidoService::class)->crear(
            User::factory()->deRestaurante($this->cevicheria)->create(),
            [['producto_id' => $this->ceviche->id, 'cantidad' => 1]],
            \App\Enums\TipoEntrega::Retiro,
        );
        app(TenantManager::class)->setTenant($this->pizzeria);

        $this->api($this->cocina, 'GET', "/pedidos/{$ajeno->id}")->assertNotFound();
        $this->api($this->cocina, 'POST', "/pedidos/{$ajeno->id}/aceptar")->assertNotFound();
    }

    // ===== Transiciones (RF-41) =====

    public function test_flujo_completo_por_la_api(): void
    {
        $id = $this->crearPedido();

        $this->api($this->cliente, 'POST', "/pedidos/{$id}/pagar", ['metodo' => 'tarjeta'])
            ->assertOk()->assertJsonPath('data.estado', 'pagado')->assertJsonPath('data.pagos.0.tipo', 'pago');
        $this->api($this->cocina, 'POST', "/pedidos/{$id}/aceptar")->assertJsonPath('data.estado', 'en_preparacion');
        $this->api($this->cocina, 'POST', "/pedidos/{$id}/listo")->assertJsonPath('data.estado', 'listo');

        // El repartidor ve el delivery listo en su lista y lo toma.
        $this->api($this->repartidor, 'GET', '/pedidos')->assertJsonPath('data.0.id', $id);
        $this->api($this->repartidor, 'POST', "/pedidos/{$id}/tomar")->assertJsonPath('data.estado', 'en_camino');
        $this->api($this->repartidor, 'POST', "/pedidos/{$id}/entregar")->assertJsonPath('data.estado', 'entregado');

        $this->assertSame(EstadoPedido::Entregado, Pedido::find($id)->estado);
    }

    public function test_rol_equivocado_da_403_y_estado_equivocado_da_409(): void
    {
        $id = $this->crearPedido();

        $this->api($this->repartidor, 'POST', "/pedidos/{$id}/aceptar")->assertForbidden();
        $this->api($this->cocina, 'POST', "/pedidos/{$id}/pagar", ['metodo' => 'tarjeta'])->assertForbidden();

        // Cocina, pero el pedido aún no está pagado -> 409 con mensaje.
        $this->api($this->cocina, 'POST', "/pedidos/{$id}/aceptar")
            ->assertStatus(409)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'Pendiente de pago'));

        // Otro cliente no puede pagar ni cancelar un pedido ajeno.
        $otro = User::factory()->deRestaurante($this->pizzeria)->create();
        $this->api($otro, 'POST', "/pedidos/{$id}/cancelar")->assertForbidden();
    }

    public function test_acciones_validan_sus_datos(): void
    {
        $id = $this->crearPedido();

        $this->api($this->cliente, 'POST', "/pedidos/{$id}/pagar", ['metodo' => 'bitcoin'])
            ->assertUnprocessable()->assertJsonValidationErrors('metodo');

        $this->api($this->cliente, 'POST', "/pedidos/{$id}/pagar", ['metodo' => 'transferencia'])->assertOk();
        $this->api($this->cocina, 'POST', "/pedidos/{$id}/rechazar")
            ->assertUnprocessable()->assertJsonValidationErrors('motivo');

        $this->api($this->cocina, 'POST', "/pedidos/{$id}/inventada")->assertNotFound();
    }

    public function test_el_cliente_cancela_y_se_reembolsa(): void
    {
        $id = $this->crearPedido('retiro');
        $this->api($this->cliente, 'POST', "/pedidos/{$id}/pagar", ['metodo' => 'tarjeta']);

        $this->api($this->cliente, 'POST', "/pedidos/{$id}/cancelar", ['motivo' => 'Me equivoqué'])
            ->assertOk()
            ->assertJsonPath('data.estado', 'cancelado')
            ->assertJsonPath('data.pagos.1.tipo', 'reembolso');
    }
}
