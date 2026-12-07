<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Líneas de un pedido: qué producto, cuántos y a qué precio.
 *
 * RN-10: el precio (y el nombre) del producto se COPIAN aquí al crear el pedido.
 * Si mañana la pizza sube de precio o cambia de nombre, los pedidos viejos no cambian.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detalle_pedido', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete(); // no borrar productos ya vendidos
            $table->string('nombre_producto');
            $table->unsignedSmallInteger('cantidad');
            $table->decimal('precio_unitario', 8, 2);
            $table->decimal('subtotal', 10, 2);        // cantidad × precio_unitario
            $table->string('notas')->nullable();       // "sin cebolla"
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detalle_pedido');
    }
};
