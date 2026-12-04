<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Rol;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * El registro funciona distinto según DÓNDE se haga:
 *
 * - Dominio central (localhost):        se registra un RESTAURANTE nuevo + su usuario administrador.
 * - Subdominio (pizzeria.localhost):    se registra un CLIENTE de ese restaurante.
 */
class RegisteredUserController extends Controller
{
    public function create(TenantManager $tenancy): View
    {
        return view('auth.register', ['tenant' => $tenancy->tenant()]);
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request, TenantManager $tenancy): RedirectResponse
    {
        return $tenancy->hasTenant()
            ? $this->registrarCliente($request, $tenancy->tenant())
            : $this->registrarRestaurante($request);
    }

    private function registrarRestaurante(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'restaurante' => ['required', 'string', 'max:255'],
            ...$this->reglasUsuario(),
        ]);

        // Transacción: o se crean el restaurante Y el admin, o no se crea nada.
        // Sin ella, si fallara la creación del usuario quedaría un restaurante huérfano.
        $tenant = DB::transaction(function () use ($data) {
            $tenant = Tenant::create([
                'nombre' => $data['restaurante'],
                'slug' => $this->slugUnico($data['restaurante']),
            ]);

            $admin = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'tenant_id' => $tenant->id,   // explícito: en el dominio central no hay tenant en contexto
                'rol' => Rol::Admin,
            ]);

            event(new Registered($admin));

            return $tenant;
        });

        // La sesión es por subdominio, así que el admin inicia sesión en el de su restaurante.
        return redirect()->to($tenant->url($request, '/login'))
            ->with('status', "Restaurante creado. Inicia sesión en {$tenant->nombre}.");
    }

    private function registrarCliente(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate($this->reglasUsuario());

        // tenant_id lo asigna solo el trait BelongsToTenant (hay tenant en contexto).
        $cliente = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'rol' => Rol::Cliente,
        ]);

        event(new Registered($cliente));

        Auth::login($cliente);

        return redirect(route('dashboard', absolute: false));
    }

    /** Reglas comunes de los datos del usuario. */
    private function reglasUsuario(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // El email es único en todo el sistema (un email = una cuenta).
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ];
    }

    /** "Pizzería La Esquina" -> "pizzeria-la-esquina" (o "-1", "-2"... si ya existe). */
    private function slugUnico(string $nombre): string
    {
        $base = Str::slug($nombre);
        $slug = $base;
        $i = 1;

        while (Tenant::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
