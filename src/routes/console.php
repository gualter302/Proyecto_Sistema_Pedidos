<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Tareas programadas (Fase 5). Las ejecuta el servicio "scheduler" de docker-compose
 * con `php artisan schedule:work`, que revisa esta lista cada minuto.
 *
 * withoutOverlapping(): si una ejecución tarda más de un minuto, la siguiente no arranca
 * encima (evita procesar el mismo pedido dos veces en paralelo).
 */
Schedule::command('pedidos:expirar')->everyMinute()->withoutOverlapping();
