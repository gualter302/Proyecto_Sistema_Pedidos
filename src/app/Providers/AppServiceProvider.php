<?php

namespace App\Providers;

use App\Http\Middleware\EnsureRol;
use App\Tenancy\TenantManager;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Una sola instancia por request: el middleware la llena y el resto la lee.
        $this->app->singleton(TenantManager::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Fase 6: las acciones de un componente Livewire llegan por AJAX a /livewire/update,
        // no a la ruta de la página. Los middleware "persistentes" se vuelven a aplicar en esas
        // llamadas con los mismos parámetros que tenía la ruta original (ej: rol:admin,cocina,repartidor).
        // auth ya es persistente por defecto; agregamos nuestro control de rol.
        Livewire::addPersistentMiddleware([EnsureRol::class]);
    }
}
