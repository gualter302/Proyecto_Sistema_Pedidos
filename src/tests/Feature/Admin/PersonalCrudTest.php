<?php

namespace Tests\Feature\Admin;

use App\Enums\Rol;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Paso 2.5: gestión del personal (RF-07).
 */
class PersonalCrudTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $pizzeria;

    private User $admin;

    private string $url = 'http://pizzeria.localhost/admin/personal';

    protected function setUp(): void
    {
        parent::setUp();

        $this->pizzeria = Tenant::factory()->create(['slug' => 'pizzeria']);
        $this->admin = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Admin)->create();
    }

    private function empleado(Rol $rol = Rol::Cocina, ?Tenant $tenant = null): User
    {
        return User::factory()->deRestaurante($tenant ?? $this->pizzeria)->conRol($rol)->create();
    }

    public function test_solo_el_admin_puede_entrar(): void
    {
        $this->actingAs($this->empleado())->get($this->url)->assertForbidden();
        $this->actingAs($this->admin)->get($this->url)->assertOk();
    }

    public function test_lista_solo_personal_del_restaurante(): void
    {
        $cocinero = $this->empleado(Rol::Cocina);
        $cliente = $this->empleado(Rol::Cliente);
        $ajeno = $this->empleado(Rol::Repartidor, Tenant::factory()->create(['slug' => 'cevicheria']));

        $this->actingAs($this->admin)->get($this->url)
            ->assertSee($cocinero->email)
            ->assertDontSee($cliente->email)
            ->assertDontSee($ajeno->email);
    }

    public function test_crear_empleado_en_el_restaurante_actual(): void
    {
        $this->actingAs($this->admin)->post($this->url, [
            'name' => 'Rosa Repartidora', 'email' => 'rosa@pizzeria.test', 'rol' => 'repartidor',
            'password' => 'clave-segura-123', 'password_confirmation' => 'clave-segura-123',
            'tenant_id' => 999, // intento de inyección: se ignora
        ])->assertRedirect('/admin/personal')->assertSessionHasNoErrors();

        $rosa = User::withoutGlobalScopes()->firstWhere('email', 'rosa@pizzeria.test');
        $this->assertSame($this->pizzeria->id, $rosa->tenant_id);
        $this->assertSame(Rol::Repartidor, $rosa->rol);
        $this->assertTrue($rosa->activo);
        $this->assertNotNull($rosa->email_verified_at);
    }

    public function test_no_puede_crear_admins_ni_clientes(): void
    {
        foreach (['admin', 'cliente'] as $rol) {
            $this->actingAs($this->admin)->post($this->url, [
                'name' => 'X', 'email' => "x-{$rol}@test.com", 'rol' => $rol,
                'password' => 'clave-segura-123', 'password_confirmation' => 'clave-segura-123',
            ])->assertSessionHasErrors('rol');
        }
    }

    public function test_el_correo_es_unico_en_todo_el_sistema(): void
    {
        $ajeno = $this->empleado(Rol::Cocina, Tenant::factory()->create(['slug' => 'cevicheria']));

        $this->actingAs($this->admin)->post($this->url, [
            'name' => 'Copia', 'email' => $ajeno->email, 'rol' => 'cocina',
            'password' => 'clave-segura-123', 'password_confirmation' => 'clave-segura-123',
        ])->assertSessionHasErrors('email');
    }

    public function test_editar_sin_clave_conserva_la_anterior(): void
    {
        $cocinero = $this->empleado();
        $claveAnterior = $cocinero->password;

        $this->actingAs($this->admin)->put("{$this->url}/{$cocinero->id}", [
            'name' => 'Nuevo nombre', 'email' => $cocinero->email, 'rol' => 'repartidor', 'password' => '',
        ])->assertSessionHasNoErrors();

        $cocinero->refresh();
        $this->assertSame('Nuevo nombre', $cocinero->name);
        $this->assertSame(Rol::Repartidor, $cocinero->rol);
        $this->assertSame($claveAnterior, $cocinero->password);
    }

    public function test_no_edita_clientes_admins_ni_usuarios_de_otro_restaurante(): void
    {
        $cliente = $this->empleado(Rol::Cliente);
        $ajeno = $this->empleado(Rol::Cocina, Tenant::factory()->create(['slug' => 'cevicheria']));

        $this->actingAs($this->admin)->get("{$this->url}/{$cliente->id}/edit")->assertNotFound();
        $this->actingAs($this->admin)->get("{$this->url}/{$this->admin->id}/edit")->assertNotFound();
        $this->actingAs($this->admin)->patch("{$this->url}/{$ajeno->id}/estado")->assertNotFound();

        $this->assertTrue($ajeno->fresh()->activo);
    }

    public function test_un_empleado_desactivado_no_puede_iniciar_sesion(): void
    {
        $cocinero = $this->empleado();

        $this->actingAs($this->admin)->patch("{$this->url}/{$cocinero->id}/estado")->assertSessionHas('status');
        $this->assertFalse($cocinero->fresh()->activo);

        auth()->logout();
        $this->post('http://pizzeria.localhost/login', ['email' => $cocinero->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        // Reactivarlo le devuelve el acceso.
        $this->actingAs($this->admin)->patch("{$this->url}/{$cocinero->id}/estado");
        auth()->logout();
        $this->post('http://pizzeria.localhost/login', ['email' => $cocinero->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($cocinero->fresh());
    }

    public function test_si_lo_desactivan_con_sesion_abierta_se_cierra(): void
    {
        $cocinero = $this->empleado();
        $cocinero->update(['activo' => false]);

        $this->actingAs($cocinero)->get('http://pizzeria.localhost/dashboard')
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
