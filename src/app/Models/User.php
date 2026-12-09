<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Rol;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'tenant_id', 'rol', 'activo'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    // HasApiTokens (Fase 7): $user->createToken('celular') emite tokens de la API (Sanctum).
    use BelongsToTenant, HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'rol' => Rol::class,   // la BD guarda 'cocina'; en PHP obtenemos Rol::Cocina
            'activo' => 'boolean',
        ];
    }

    /** Pedidos hechos por este usuario como cliente. */
    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class, 'cliente_id');
    }

    /**
     * ¿Puede eliminar su propia cuenta desde el perfil? Solo un cliente sin pedidos:
     *   - el personal (cocina/repartidor) lo desactiva el admin, no se borra solo;
     *   - el admin no puede dejar el restaurante sin dueño;
     *   - un cliente con pedidos se conserva por el historial y los reportes
     *     (además, pedidos.cliente_id tiene restrictOnDelete).
     */
    public function puedeEliminarCuenta(): bool
    {
        return $this->tieneRol(Rol::Cliente) && ! $this->pedidos()->exists();
    }

    /** ¿El usuario tiene alguno de estos roles? Ej: $user->tieneRol(Rol::Admin, Rol::Cocina) */
    public function tieneRol(Rol ...$roles): bool
    {
        return in_array($this->rol, $roles, true);
    }
}
