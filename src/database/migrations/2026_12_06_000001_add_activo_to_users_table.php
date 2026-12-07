<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paso 2.5: el admin puede DESACTIVAR a un empleado en lugar de borrarlo.
 *
 * ¿Por qué no borrarlo? En la fase 3 los pedidos guardarán quién los cocinó o
 * entregó; borrar al usuario rompería ese historial. Un usuario inactivo
 * simplemente no puede iniciar sesión.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('activo')->default(true)->after('rol');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('activo');
        });
    }
};
