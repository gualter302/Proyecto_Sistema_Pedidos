<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla de tenants: cada fila es un RESTAURANTE que usa el sistema.
 * Además del nombre y el slug (subdominio), guarda las reglas de negocio
 * propias de cada restaurante que usaremos en el flujo de pedidos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('slug')->unique();           // "pizzeria" -> pizzeria.localhost
            $table->string('telefono')->nullable();
            $table->string('direccion')->nullable();
            $table->time('hora_apertura')->default('08:00');
            $table->time('hora_cierre')->default('22:00');
            $table->decimal('costo_envio', 8, 2)->default(1.50);   // decimal, nunca float, para dinero
            $table->decimal('monto_minimo', 8, 2)->default(5.00);
            $table->boolean('activo')->default(true);    // un restaurante suspendido no atiende
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
