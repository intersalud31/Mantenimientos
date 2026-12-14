<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ti_equipo_asignaciones', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('equipo_id')->constrained('usuarios')->restrictOnDelete();
            $table->string('anterior_nombre', 150);
            $table->string('nuevo_nombre', 150);
            $table->date('fecha_inicio');
            $table->integer('codigo_activo');
            $table->string('serial_equipo', 150);
            $table->string('actor_reference', 120);
            $table->uuid('request_id')->unique();
            $table->timestamp('created_at', 6);
            $table->index(['equipo_id', 'id']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('El historial de asignaciones requiere recuperación revisada.');
    }
};
