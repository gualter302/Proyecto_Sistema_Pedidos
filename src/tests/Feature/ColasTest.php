<?php

namespace Tests\Feature;

use App\Enums\EstadoPedido;
use App\Enums\MetodoPago;
use App\Enums\Rol;
use App\Enums\TipoEntrega;
use App\Jobs\GenerarComprobantePedido;
use App\Models\Categoria;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\EstadoPedidoCambiado;
use App\Services\FlujoPedidoService;
use App\Services\PedidoService;
use App\Tenancy\TenantManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Fase 9: trabajos en segundo plano (cola en Redis en Docker, "sync" en las pruebas),
 * ruta PUT /api/pedidos/{id}/estado y endpoint de salud /up.
 */
class ColasTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $cliente;

    private Pedido $pedido;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-07 13:00');
        Storage::fake('local');

        $this->tenant = Tenant::factory()->create(['slug' => 'pizzeria', 'hora_apertura' => '08:00', 'hora_cierre' => '22:00', 'costo_envio' => 1, 'monto_minimo' => 5]);
        app(TenantManager::class)->setTenant($this->tenant);

        $this->cliente = User::factory()->deRestaurante($this->tenant)->create();
        $producto = Producto::factory()->create(['categoria_id' => Categoria::factory()->create()->id, 'precio' => 8]);
        $this->pedido = app(PedidoService::class)->crear($this->cliente, [['producto_id' => $producto->id, 'cantidad' => 1]], TipoEntrega::Retiro);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_pagar_encola_el_comprobante_pdf(): void
    {
        Queue::fake();

        app(FlujoPedidoService::class)->pagar($this->pedido, $this->cliente, MetodoPago::Tarjeta);

        Queue::assertPushed(GenerarComprobantePedido::class, fn ($job) => $job->pedido->is($this->pedido));
    }

    public function test_el_job_genera_el_pdf_y_el_cliente_lo_descarga(): void
    {
        // Con la cola "sync" de las pruebas el job se ejecuta al momento.
        app(FlujoPedidoService::class)->pagar($this->pedido, $this->cliente, MetodoPago::Tarjeta);

        $ruta = GenerarComprobantePedido::ruta($this->pedido);
        Storage::disk('local')->assertExists($ruta);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($ruta));

        $this->actingAs($this->cliente)->get("http://pizzeria.localhost/pedidos/{$this->pedido->id}/comprobante")
            ->assertOk()->assertDownload("comprobante-{$this->pedido->numero()}.pdf");

        // Otro cliente no puede bajarlo.
        $otro = User::factory()->deRestaurante($this->tenant)->create();
        $this->actingAs($otro)->get("http://pizzeria.localhost/pedidos/{$this->pedido->id}/comprobante")->assertForbidden();
    }

    public function test_sin_comprobante_la_api_responde_404(): void
    {
        Sanctum::actingAs($this->cliente);

        $this->getJson("http://pizzeria.localhost/api/pedidos/{$this->pedido->id}/comprobante")
            ->assertNotFound()->assertJsonPath('message', 'El comprobante todavía no está disponible.');
    }

    public function test_la_notificacion_se_encola_y_tambien_va_por_correo(): void
    {
        Notification::fake();
        $flujo = app(FlujoPedidoService::class);
        $cocina = User::factory()->deRestaurante($this->tenant)->conRol(Rol::Cocina)->create();

        $flujo->pagar($this->pedido, $this->cliente, MetodoPago::Tarjeta);
        $flujo->aceptar($this->pedido, $cocina);

        $this->assertInstanceOf(ShouldQueue::class, new EstadoPedidoCambiado($this->pedido->fresh()));
        Notification::assertSentTo($this->cliente, EstadoPedidoCambiado::class, function ($n, array $canales) {
            // Guarda el estado del momento, aunque el pedido avance antes de que el worker la procese.
            return $canales === ['database', 'mail'] && $n->estado === EstadoPedido::EnPreparacion;
        });
    }

    public function test_put_estado_cambia_el_pedido_por_la_api(): void
    {
        Sanctum::actingAs($this->cliente);
        $url = "http://pizzeria.localhost/api/pedidos/{$this->pedido->id}/estado";

        $this->putJson($url, ['accion' => 'pagar', 'metodo' => 'tarjeta'])
            ->assertOk()->assertJsonPath('data.estado', 'pagado');

        $this->putJson($url, ['accion' => 'volar'])->assertUnprocessable()->assertJsonValidationErrors('accion');
        $this->putJson($url, ['accion' => 'aceptar'])->assertForbidden(); // el cliente no acepta pedidos

        $cocina = User::factory()->deRestaurante($this->tenant)->conRol(Rol::Cocina)->create();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($cocina);
        $this->putJson($url, ['accion' => 'aceptar'])->assertOk()->assertJsonPath('data.estado', 'en_preparacion');
        $this->putJson($url, ['accion' => 'aceptar'])->assertStatus(409);
    }

    public function test_up_responde_cuando_la_base_esta_disponible(): void
    {
        $this->get('http://localhost/up')->assertOk();
    }
}
