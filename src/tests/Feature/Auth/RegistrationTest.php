<?php

namespace Tests\Feature\Auth;

use App\Enums\Rol;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $this->get('/register')->assertStatus(200)->assertSee('Nombre del restaurante');
    }

    public function test_en_dominio_central_se_registra_un_restaurante_con_su_admin(): void
    {
        $response = $this->post('/register', [
            'restaurante' => 'Pizzería La Esquina',
            'name' => 'Mario',
            'email' => 'mario@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $tenant = Tenant::where('slug', 'pizzeria-la-esquina')->firstOrFail();
        $admin = User::where('email', 'mario@example.com')->firstOrFail();

        $this->assertSame($tenant->id, $admin->tenant_id);
        $this->assertSame(Rol::Admin, $admin->rol);
        $response->assertRedirect('http://pizzeria-la-esquina.localhost:8002/login');
        $this->assertGuest(); // inicia sesión después, en su subdominio
    }

    public function test_slug_repetido_recibe_sufijo(): void
    {
        Tenant::factory()->create(['nombre' => 'Mi Local', 'slug' => 'mi-local']);

        $this->post('/register', [
            'restaurante' => 'Mi Local',
            'name' => 'Ana',
            'email' => 'ana@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertDatabaseHas('tenants', ['slug' => 'mi-local-1']);
    }

    public function test_en_subdominio_se_registra_un_cliente_de_ese_restaurante(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'pizzeria']);

        $this->get('http://pizzeria.localhost/register')->assertOk()->assertDontSee('Nombre del restaurante');

        $response = $this->post('http://pizzeria.localhost/register', [
            'name' => 'Cliente',
            'email' => 'cliente@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $cliente = User::where('email', 'cliente@example.com')->firstOrFail();

        $this->assertSame($tenant->id, $cliente->tenant_id); // asignado por BelongsToTenant
        $this->assertSame(Rol::Cliente, $cliente->rol);
        $this->assertAuthenticated();
        $response->assertRedirect('/dashboard');
    }
}
