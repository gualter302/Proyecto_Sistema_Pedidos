<?php

namespace App\Tenancy;

use App\Models\Tenant;

/**
 * Guarda "en qué restaurante estamos" durante el request actual.
 *
 * Se registra como SINGLETON en AppServiceProvider: Laravel crea una sola
 * instancia por request, así que el middleware ResolveTenant la llena y
 * después cualquier modelo, controlador o vista lee el mismo valor.
 */
class TenantManager
{
    private ?Tenant $tenant = null;

    public function setTenant(?Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function tenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->id;
    }

    /** true si estamos en un subdominio de restaurante; false en el dominio central. */
    public function hasTenant(): bool
    {
        return $this->tenant !== null;
    }
}
