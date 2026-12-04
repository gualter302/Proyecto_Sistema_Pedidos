<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Receta = qué ingredientes y cuánto de cada uno lleva un producto.
 *
 * Es una tabla PIVOTE de una relación muchos a muchos:
 *  - un producto usa muchos ingredientes,
 *  - un ingrediente se usa en muchos productos.
 * La columna extra "cantidad" es la porción por unidad de producto.
 *
 * No lleva tenant_id: hereda el restaurante del producto y del ingrediente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recetas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->foreignId('ingrediente_id')->constrained('ingredientes')->restrictOnDelete();
            $table->decimal('cantidad', 10, 2);
            $table->timestamps();

            $table->unique(['producto_id', 'ingrediente_id']); // un ingrediente una vez por receta
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recetas');
    }
};
