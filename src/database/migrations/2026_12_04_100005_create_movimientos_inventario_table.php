<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de movimientos de inventario (entradas, reservas, consumos...).
 * Nunca se edita ni se borra un movimiento: es un registro de auditoría.
 *
 * La columna pedido_id se agregará en la Fase 3, cuando exista la tabla pedidos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('movimientos_inventario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingrediente_id')->constrained('ingredientes')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // quién lo hizo (null = sistema)
            $table->string('tipo', 20);                 // Enum TipoMovimiento
            $table->decimal('cantidad', 10, 2);         // positiva; solo un "ajuste" puede ser negativo (diferencia del conteo)
            $table->string('nota')->nullable();
            $table->timestamps();

            $table->index(['ingrediente_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('movimientos_inventario');
    }
};
