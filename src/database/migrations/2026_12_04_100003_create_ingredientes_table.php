<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ingredientes (materia prima) con su stock.
 *
 * Dos columnas de stock (regla RN-05):
 *  - stock_actual:    lo que hay físicamente en la bodega.
 *  - stock_reservado: lo comprometido por pedidos que aún no se preparan.
 *  Disponible para nuevos pedidos = stock_actual - stock_reservado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ingredientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('nombre', 100);
            $table->string('unidad', 5);                             // Enum UnidadMedida: g, ml, u
            $table->decimal('stock_actual', 10, 2)->default(0);
            $table->decimal('stock_reservado', 10, 2)->default(0);
            $table->decimal('stock_minimo', 10, 2)->default(0);      // por debajo => alerta
            $table->timestamps();

            $table->unique(['tenant_id', 'nombre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ingredientes');
    }
};
