<?php

namespace Tests\Feature;

use App\Enums\Rol;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Pruebas del aislamiento entre restaurantes (multitenancy) y de los roles.
 */
class TenancyTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $pizzeria;

    private Tenant $cevicheria;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pizzeria = Tenant::factory()->create(['nombre' => 'Pizzería', 'slug' => 'pizzeria']);
        $this->cevicheria = Tenant::factory()->create(['nombre' => 'Cevichería', 'slug' => 'cevicheria']);
    }

    public function test_subdominio_inexistente_devuelve_404(): void
    {
        $this->get('http://noexiste.localhost/')->assertNotFound();
    }

    public function test_restaurante_inactivo_devuelve_404(): void
    {
        $this->pizzeria->update(['activo' => false]);

        $this->get('http://pizzeria.localhost/')->assertNotFound();
    }

    public function test_cada_subdominio_muestra_su_restaurante(): void
    {
        $this->get('http://pizzeria.localhost/')->assertOk()->assertSee('Pizzería');
        $this->get('http://cevicheria.localhost/')->assertOk()->assertSee('Cevichería');
        $this->get('http://localhost/')->assertOk()->assertSee('Registrar mi restaurante');
    }

    public function test_global_scope_filtra_usuarios_por_restaurante(): void
    {
        User::factory()->deRestaurante($this->pizzeria)->count(3)->create();
        User::factory()->deRestaurante($this->cevicheria)->count(2)->create();

        $tenancy = app(TenantManager::class);

        $tenancy->setTenant($this->pizzeria);
        $this->assertSame(3, User::count());

        $tenancy->setTenant($this->cevicheria);
        $this->assertSame(2, User::count());
    }

    public function test_usuario_no_puede_iniciar_sesion_en_otro_restaurante(): void
    {
        $user = User::factory()->deRestaurante($this->cevicheria)->create();

        $this->post('http://pizzeria.localhost/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        // En pizzeria.localhost la consulta del login solo ve usuarios de la pizzería.
        $this->assertGuest();
    }

    public function test_usuario_inicia_sesion_en_su_restaurante(): void
    {
        $user = User::factory()->deRestaurante($this->pizzeria)->create();

        $this->post('http://pizzeria.localhost/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_en_dominio_central_redirige_al_subdominio(): void
    {
        $user = User::factory()->deRestaurante($this->pizzeria)->create();

        $this->post('http://localhost/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('http://pizzeria.localhost/login');

        $this->assertGuest();
    }

    public function test_route_model_binding_respeta_el_restaurante(): void
    {
        // Ruta temporal solo para la prueba: /usuarios/{user} devuelve el nombre del usuario.
        Route::middleware('web')->get('/usuarios/{user}', fn (User $user) => $user->name);

        $deCevicheria = User::factory()->deRestaurante($this->cevicheria)->create();

        // Desde la pizzería NO se puede "ver" un usuario de la cevichería cambiando el ID en la URL.
        $this->get("http://pizzeria.localhost/usuarios/{$deCevicheria->id}")->assertNotFound();
        $this->get("http://cevicheria.localhost/usuarios/{$deCevicheria->id}")->assertOk();
    }

    public function test_dashboard_del_admin_muestra_conteo_por_rol(): void
    {
        $admin = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Admin)->create();
        User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Cocina)->count(2)->create();
        User::factory()->deRestaurante($this->cevicheria)->conRol(Rol::Cocina)->count(5)->create();

        $this->actingAs($admin)
            ->get('http://pizzeria.localhost/dashboard')
            ->assertOk()
            ->assertSee('Administrador')
            ->assertViewHas('usuariosPorRol', fn ($conteo) => $conteo['cocina'] === 2); // no cuenta los 5 de la cevichería
    }

    public function test_middleware_de_rol_bloquea_roles_no_permitidos(): void
    {
        Route::middleware(['web', 'auth', 'rol:admin,cocina'])->get('/solo-cocina', fn () => 'ok');

        $cocina = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Cocina)->create();
        $cliente = User::factory()->deRestaurante($this->pizzeria)->conRol(Rol::Cliente)->create();

        $this->actingAs($cocina)->get('http://pizzeria.localhost/solo-cocina')->assertOk();
        $this->actingAs($cliente)->get('http://pizzeria.localhost/solo-cocina')->assertForbidden();
    }
}
