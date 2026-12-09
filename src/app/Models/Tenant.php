<?php

namespace App\Models;

use Carbon\CarbonInterface;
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

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }

    public function ingredientes(): HasMany
    {
        return $this->hasMany(Ingrediente::class);
    }

    /**
     * ¿El restaurante está atendiendo en este momento? (RN-02; lo usa PedidoService)
     * Las horas se guardan como "08:00:00"; comparar textos HH:MM:SS funciona porque
     * tienen el mismo formato. La hora actual usa la zona America/Guayaquil (config/app.php).
     */
    public function estaAbierto(?CarbonInterface $momento = null): bool
    {
        $hora = ($momento ?? now())->format('H:i:s');

        return $hora >= $this->horaCompleta($this->hora_apertura)
            && $hora < $this->horaCompleta($this->hora_cierre);
    }

    /** "08:00" o "08:00:00" -> "08:00:00" (SQLite guarda lo que recibe; PostgreSQL siempre con segundos). */
    private function horaCompleta(string $hora): string
    {
        return strlen($hora) === 5 ? $hora.':00' : substr($hora, 0, 8);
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
