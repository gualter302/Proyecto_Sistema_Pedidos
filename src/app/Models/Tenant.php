<?php

namespace App\Models;

use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

/**
 * Un restaurante que usa el sistema (tenant).
 * Este modelo NO usa BelongsToTenant: es la tabla "dueña", no pertenece a otro tenant.
 */
#[Fillable(['nombre', 'slug', 'telefono', 'direccion', 'hora_apertura', 'hora_cierre', 'costo_envio', 'monto_minimo', 'activo'])]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'costo_envio' => 'decimal:2',
            'monto_minimo' => 'decimal:2',
            'activo' => 'boolean',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function categorias(): HasMany
    {
        return $this->hasMany(Categoria::class);
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class);
    }

    public function ingredientes(): HasMany
    {
        return $this->hasMany(Ingrediente::class);
    }

    /**
     * URL absoluta del subdominio del restaurante, conservando esquema y puerto.
     * Ej: en http://localhost:8002, para slug "pizzeria" -> http://pizzeria.localhost:8002/login
     */
    public function url(Request $request, string $path = ''): string
    {
        $port = $request->getPort();
        $defaultPort = $request->getScheme() === 'https' ? 443 : 80;

        return $request->getScheme().'://'
            .$this->slug.'.'.config('app.central_domain')
            .($port !== $defaultPort ? ':'.$port : '')
            .$path;
    }
}
