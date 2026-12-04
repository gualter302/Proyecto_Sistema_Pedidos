<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Categorías del menú de cada restaurante (Pizzas, Bebidas, Postres...).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('nombre', 100);
            $table->string('descripcion')->nullable();
            $table->unsignedSmallInteger('orden')->default(0);  // posición en el menú
            $table->boolean('activo')->default(true);
            $table->timestamps();

            // El nombre se repite entre restaurantes ("Bebidas" en ambos),
            // pero no dentro del mismo restaurante.
            $table->unique(['tenant_id', 'nombre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categorias');
    }
};
