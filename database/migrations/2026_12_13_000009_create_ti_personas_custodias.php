<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ti_personas', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('nombre', 150);
            $table->string('nombre_clave', 150)->unique();
            $table->string('correo', 254)->nullable()->unique();
            $table->timestamps();
        });
        Schema::create('ti_equipo_custodias', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->foreignId('equipo_id')->primary()->constrained('usuarios')->restrictOnDelete();
            // Null means explicitly returned, never an inferred legacy assignment.
            $table->foreignId('persona_id')->nullable()->constrained('ti_personas')->restrictOnDelete();
        });
        Schema::create('ti_asignacion_detalles', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->foreignId('asignacion_id')->primary()->constrained('ti_equipo_asignaciones')->restrictOnDelete();
            $table->string('tipo', 12);
            $table->foreignId('anterior_persona_id')->nullable()->constrained('ti_personas')->restrictOnDelete();
            $table->foreignId('persona_id')->nullable()->constrained('ti_personas')->restrictOnDelete();
            $table->foreignId('anterior_area_id')->nullable()->constrained('areas')->restrictOnDelete();
            $table->foreignId('area_id')->nullable()->constrained('areas')->restrictOnDelete();
            $table->string('correo', 254)->nullable();
            $table->char('payload_hash', 64);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La recuperación de personas y custodia requiere revisión y respaldo.');
    }
};
