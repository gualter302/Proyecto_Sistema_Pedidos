<?php

namespace Tests\Feature\Admin;

use App\Enums\Rol;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Paso 2.5: datos del restaurante (RF-08).
 */
class RestauranteConfigTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $pizzeria;

    private User $admin;

    private string $url = 'http://pizzeria.localhost/admin/restaurante';

    private array $datos = [
        'nombre' => 'Pizzería Napoli', 'telefono' => '0991234567', 'direccion' => 'Av. 9 de Octubre',
        'hora_apertura' => '11:00', 'hora_cierre' => '23:00', 'costo_envio' => '2.25', 'monto_minimo' => '10',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->pizzeria = Tenant::factory()->create(['slug' => 'pizzeria']);
        $this->admin = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Admin)->create();
    }

    public function test_solo_el_admin_puede_entrar(): void
    {
        $cocina = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Cocina)->create();

        $this->actingAs($cocina)->get($this->url)->assertForbidden();
        $this->actingAs($this->admin)->get($this->url)->assertOk()->assertSee($this->pizzeria->nombre);
    }

    public function test_actualiza_los_datos_del_restaurante_actual(): void
    {
        $otro = Tenant::factory()->create(['slug' => 'cevicheria', 'costo_envio' => 1.50]);

        $this->actingAs($this->admin)->put($this->url, $this->datos + ['slug' => 'hackeado', 'activo' => false])
            ->assertRedirect('/admin/restaurante')->assertSessionHasNoErrors();

        $this->pizzeria->refresh();
        $this->assertSame('Pizzería Napoli', $this->pizzeria->nombre);
        $this->assertSame('2.25', $this->pizzeria->costo_envio);
        $this->assertSame('10.00', $this->pizzeria->monto_minimo);
        $this->assertSame('11:00', substr($this->pizzeria->hora_apertura, 0, 5));
        // slug y activo no se pueden cambiar desde aquí.
        $this->assertSame('pizzeria', $this->pizzeria->slug);
        $this->assertTrue($this->pizzeria->activo);
        // El otro restaurante quedó intacto.
        $this->assertSame('1.50', $otro->fresh()->costo_envio);
    }

    public function test_valida_horario_y_montos(): void
    {
        $this->actingAs($this->admin)->put($this->url, ['hora_cierre' => '10:00', 'costo_envio' => '-1', 'monto_minimo' => '1.234'] + $this->datos)
            ->assertSessionHasErrors(['hora_cierre', 'costo_envio', 'monto_minimo']);

        $this->actingAs($this->admin)->put($this->url, ['hora_apertura' => '25:00'] + $this->datos)
            ->assertSessionHasErrors('hora_apertura');
    }
}
