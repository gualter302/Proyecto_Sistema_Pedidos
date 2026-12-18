<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\FlujoPedidoController;
use App\Http\Controllers\Api\MenuController;
use App\Http\Controllers\Api\PedidoController;
use App\Http\Controllers\Api\ReporteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API REST (Fase 7) — prefijo /api, siempre en el subdominio del restaurante:
|   http://pizzeria.localhost:8002/api/menu
|--------------------------------------------------------------------------
| El grupo "api" (bootstrap/app.php) pasa por ResolveTenant + RequireTenant.
| Las rutas protegidas piden "Authorization: Bearer <token>" (auth:sanctum).
*/

Route::get('menu', MenuController::class)->name('api.menu');

// Máximo 5 intentos de login por minuto (RNF-02: límite de intentos).
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('api.login');

Route::middleware('auth:sanctum')->name('api.')->group(function () {
    Route::get('yo', [AuthController::class, 'yo'])->name('yo');
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('pedidos', [PedidoController::class, 'index'])->name('pedidos.index');
    Route::post('pedidos', [PedidoController::class, 'store'])->name('pedidos.store');
    Route::get('pedidos/{pedido}', [PedidoController::class, 'show'])->name('pedidos.show');
    Route::post('pedidos/{pedido}/{accion}', FlujoPedidoController::class)
        ->whereIn('accion', array_keys(FlujoPedidoController::ACCIONES))
        ->name('pedidos.accion');
    // Fase 9: forma REST de la misma transición (acción en el cuerpo) y comprobante PDF del job.
    Route::put('pedidos/{pedido}/estado', [FlujoPedidoController::class, 'estado'])->name('pedidos.estado');
    Route::get('pedidos/{pedido}/comprobante', [PedidoController::class, 'comprobante'])->name('pedidos.comprobante');

    // Fase 7 (paso 7.2): reportes, solo el administrador.
    Route::get('reportes', ReporteController::class)->middleware('rol:admin')->name('reportes');
});
