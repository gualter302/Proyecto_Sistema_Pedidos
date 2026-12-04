<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Productos que vende el restaurante (lo que el cliente pide).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('productos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();

            // restrictOnDelete: la base de datos NO deja borrar una categoría
            // que todavía tiene productos (evita productos "huérfanos").
            $table->foreignId('categoria_id')->constrained('categorias')->restrictOnDelete();

            $table->string('nombre', 120);
            $table->text('descripcion')->nullable();
            $table->decimal('precio', 8, 2);
            $table->string('imagen')->nullable();          // ruta del archivo en storage
            $table->boolean('disponible')->default(true);  // el admin puede ocultarlo del menú
            $table->timestamps();

            $table->unique(['tenant_id', 'nombre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('productos');
    }
};
