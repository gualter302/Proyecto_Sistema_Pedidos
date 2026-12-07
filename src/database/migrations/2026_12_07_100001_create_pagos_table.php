<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pagos y reembolsos de los pedidos (Fase 5).
 *
 * Es un registro contable: nunca se edita ni se borra. Si un pedido pagado se cancela,
 * se AGREGA una fila "reembolso"; el saldo es la suma de pagos menos reembolsos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pagos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // quién lo originó (null = sistema)
            $table->string('tipo', 20);                 // Enum TipoPago: pago | reembolso
            $table->string('metodo', 20);               // Enum MetodoPago (el reembolso usa el método del pago)
            $table->decimal('monto', 10, 2);            // siempre positivo
            $table->string('referencia', 40)->unique(); // código de la transacción (simulado: SIM-...)
            $table->string('estado', 20)->default('aprobado'); // con una pasarela real podría ser "rechazado"
            $table->timestamps();

            $table->index(['pedido_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos');
    }
};
