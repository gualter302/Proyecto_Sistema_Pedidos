<?php

use App\Http\Controllers\Admin\CategoriaController;
use App\Http\Controllers\Admin\IngredienteController;
use App\Http\Controllers\Admin\PersonalController;
use App\Http\Controllers\Admin\ProductoController;
use App\Http\Controllers\Admin\ReporteController;
use App\Http\Controllers\Admin\RestauranteController;
use App\Http\Controllers\CarritoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GestionPedidoController;
use App\Http\Controllers\ImagenProductoController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\PedidoController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TransicionPedidoController;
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

// Imagen de un producto (pública: la verán los clientes en el menú). Respeta el restaurante por el binding.
Route::get('/productos/{producto}/imagen', ImagenProductoController::class)->name('productos.imagen');

// Menú público del restaurante (RF-15): sin login. En el dominio central da 404.
Route::get('/menu', MenuController::class)->name('menu');

Route::get('/dashboard', DashboardController::class)->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // ===== Administración del restaurante (solo admin) =====
    // prefix: todas las URLs empiezan con /admin
    // name:   todos los nombres de ruta empiezan con "admin." (admin.categorias.index...)
    Route::middleware('rol:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::resource('categorias', CategoriaController::class)->except('show');
        Route::resource('productos', ProductoController::class)->except('show');
        Route::resource('ingredientes', IngredienteController::class);   // show = detalle + historial
        Route::post('ingredientes/{ingrediente}/movimientos', [IngredienteController::class, 'movimiento'])
            ->name('ingredientes.movimiento');

        // Personal (RF-07). El parámetro se llama {usuario}; sin show ni destroy (se desactiva).
        Route::resource('personal', PersonalController::class)
            ->parameters(['personal' => 'usuario'])->except(['show', 'destroy']);
        Route::patch('personal/{usuario}/estado', [PersonalController::class, 'estado'])->name('personal.estado');

        // Datos del restaurante actual (RF-08): sin {id}, siempre es el del subdominio.
        Route::get('restaurante', [RestauranteController::class, 'edit'])->name('restaurante.edit');
        Route::put('restaurante', [RestauranteController::class, 'update'])->name('restaurante.update');

        // Fase 7 (RF-42 a RF-44): ventas, más vendidos y tiempos por etapa.
        Route::get('reportes', ReporteController::class)->name('reportes.index');
    });

    // ===== Cliente: carrito y pedidos (Fase 3) =====
    Route::middleware('rol:cliente')->group(function () {
        Route::get('carrito', [CarritoController::class, 'index'])->name('carrito.index');
        Route::post('carrito/{producto}', [CarritoController::class, 'agregar'])->name('carrito.agregar');
        Route::patch('carrito/{producto}', [CarritoController::class, 'actualizar'])->name('carrito.actualizar');
        Route::delete('carrito/{producto}', [CarritoController::class, 'quitar'])->name('carrito.quitar');

        Route::post('pedidos', [PedidoController::class, 'store'])->name('pedidos.store');
        Route::get('mis-pedidos', [PedidoController::class, 'index'])->name('pedidos.index');
        Route::post('pedidos/{pedido}/pagar', [PedidoController::class, 'pagar'])->name('pedidos.pagar');       // Fase 5
        Route::post('pedidos/{pedido}/cancelar', [PedidoController::class, 'cancelar'])->name('pedidos.cancelar');
    });

    // Detalle de un pedido: el cliente (solo los suyos) y el personal. Lo decide PedidoPolicy::view.
    Route::get('pedidos/{pedido}', [PedidoController::class, 'show'])->name('pedidos.show');
    // Fase 9: comprobante PDF generado en segundo plano por la cola.
    Route::get('pedidos/{pedido}/comprobante', [PedidoController::class, 'comprobante'])->name('pedidos.comprobante');

    // ===== Personal: gestión de pedidos (Fase 4) =====
    // El middleware deja pasar solo al personal; qué botón puede usar cada uno lo decide PedidoPolicy.
    Route::middleware('rol:admin,cocina,repartidor')->group(function () {
        Route::get('gestion/pedidos', [GestionPedidoController::class, 'index'])->name('gestion.pedidos');

        Route::controller(TransicionPedidoController::class)->prefix('pedidos/{pedido}')->name('pedidos.')->group(function () {
            Route::post('aceptar', 'aceptar')->name('aceptar');
            Route::post('rechazar', 'rechazar')->name('rechazar');
            Route::post('listo', 'listo')->name('listo');
            Route::post('tomar', 'tomar')->name('tomar');
            Route::post('entregar', 'entregar')->name('entregar');
        });
    });
});

require __DIR__.'/auth.php';
