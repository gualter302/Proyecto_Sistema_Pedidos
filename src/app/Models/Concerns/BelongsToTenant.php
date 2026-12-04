<?php

namespace App\Models\Concerns;

use App\Models\Tenant;
use App\Tenancy\TenantManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aislamiento por restaurante. Cualquier modelo que use este trait:
 *
 * 1. GLOBAL SCOPE: todas sus consultas agregan automáticamente
 *    "WHERE tenant_id = <restaurante actual>". Producto::all() en
 *    pizzeria.localhost solo devuelve productos de la pizzería.
 *
 * 2. EVENTO creating: al crear un registro le pone el tenant_id solo,
 *    así nunca olvidamos asignarlo en los controladores.
 *
 * Laravel ejecuta automáticamente el método boot{NombreDelTrait}()
 * cuando el modelo se inicializa.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $query): void {
            if ($id = app(TenantManager::class)->id()) {
                // Se antepone el nombre de la tabla para evitar ambigüedad en JOINs.
                $query->where($query->getModel()->getTable().'.tenant_id', $id);
            }
        });

        static::creating(function ($model): void {
            if (! $model->tenant_id && ($id = app(TenantManager::class)->id())) {
                $model->tenant_id = $id;
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
