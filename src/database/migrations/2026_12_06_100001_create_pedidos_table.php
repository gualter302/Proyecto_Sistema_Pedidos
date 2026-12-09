<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pedidos de los clientes (Fase 3).
 *
 * Los montos se guardan ya calculados (subtotal, envío, total): son el "recibo" del
 * momento de la compra y no deben cambiar si después el restaurante cambia precios.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pedidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            // restrictOnDelete: no se puede borrar un usuario que tiene pedidos (historial).
            $table->foreignId('cliente_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('repartidor_id')->nullable()->constrained('users')->nullOnDelete(); // se asigna en la Fase 4
            $table->string('tipo_entrega', 20);          // Enum TipoEntrega
            $table->string('estado', 20);                // Enum EstadoPedido
            $table->string('direccion')->nullable();     // obligatoria solo en delivery
            $table->string('notas')->nullable();         // indicaciones generales del cliente
            $table->decimal('subtotal', 10, 2);
            $table->decimal('costo_envio', 8, 2)->default(0);
            $table->decimal('total', 10, 2);
            $table->timestamp('expira_en')->nullable();  // creado + 15 min si no se paga (Fase 5)
            $table->timestamps();

            $table->index(['tenant_id', 'estado']);      // colas de cocina/reparto: "pedidos pagados de este restaurante"
            $table->index(['cliente_id', 'created_at']); // "mis pedidos"
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pedidos');
    }
};
