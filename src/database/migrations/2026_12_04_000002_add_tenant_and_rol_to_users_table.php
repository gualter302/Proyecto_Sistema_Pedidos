<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cada usuario pertenece a un restaurante (tenant_id) y tiene un rol
 * dentro de él: admin, cocina, repartidor o cliente.
 *
 * No modificamos la migración original de users: en un proyecto real las
 * migraciones ya ejecutadas no se editan, se agregan migraciones nuevas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('tenant_id')
                ->nullable()                 // null = usuario sin restaurante (no debería pasar en uso normal)
                ->after('id')
                ->constrained()              // FK a tenants.id
                ->cascadeOnDelete();         // si se borra el restaurante, se borran sus usuarios

            $table->string('rol', 20)->default('cliente')->after('email');

            $table->index(['tenant_id', 'rol']); // consultas típicas: "los repartidores de este restaurante"
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'rol']);
            $table->dropColumn('rol');
            $table->dropConstrainedForeignId('tenant_id');
        });
    }
};
