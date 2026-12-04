<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Models\Tenant;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\Route;

// Portada: en el dominio central lista los restaurantes; en un subdominio muestra ese restaurante.
Route::get('/', function (TenantManager $tenancy) {
    return view('welcome', [
        'tenant' => $tenancy->tenant(),
        'restaurantes' => $tenancy->hasTenant() ? collect() : Tenant::where('activo', true)->orderBy('nombre')->get(),
    ]);
});

Route::get('/dashboard', DashboardController::class)->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Desde la Fase 2 las rutas se agrupan por rol, por ejemplo:
    // Route::middleware('rol:admin')->group(function () { ... menú e inventario ... });
    // Route::middleware('rol:admin,cocina')->group(function () { ... panel de cocina ... });
});

require __DIR__.'/auth.php';
