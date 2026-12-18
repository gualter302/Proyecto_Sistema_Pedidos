<?php

namespace App\Providers;

use App\Http\Middleware\EnsureRol;
use App\Tenancy\TenantManager;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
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

        // Fase 9: GET /up (sonda del healthcheck de Docker). Laravel dispara este evento antes
        // de responder; si la base o Redis no contestan, se lanza una excepción y /up da 500,
        // así Docker marca el contenedor como "unhealthy".
        Event::listen(DiagnosingHealth::class, function () {
            DB::select('select 1');

            if (in_array('redis', [config('queue.default'), config('cache.default')], true)) {
                Redis::connection()->ping();
            }
        });
    }
}
