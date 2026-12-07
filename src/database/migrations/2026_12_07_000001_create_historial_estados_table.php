<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de cambios de estado de cada pedido (RF-28, RNF-07: trazabilidad).
 *
 * Quién lo cambió, cuándo, de qué estado a cuál y por qué. Nunca se edita ni se borra.
 * Con estas fechas se calcularán los tiempos promedio por etapa en la Fase 7.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historial_estados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // null = sistema (ej: expiración)
            $table->string('estado_anterior', 20)->nullable();                     // null = el pedido se acaba de crear
            $table->string('estado_nuevo', 20);
            $table->string('motivo')->nullable();                                   // obligatorio al rechazar
            $table->timestamps();

            $table->index(['pedido_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historial_estados');
    }
};
