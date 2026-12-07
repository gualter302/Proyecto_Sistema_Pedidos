<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ahora que existe la tabla pedidos, cada reserva/consumo/liberación de stock
 * guarda a qué pedido corresponde (trazabilidad del inventario).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movimientos_inventario', function (Blueprint $table) {
            $table->foreignId('pedido_id')->nullable()->after('user_id')->constrained('pedidos')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('movimientos_inventario', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pedido_id');
        });
    }
};
