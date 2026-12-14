<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ti_equipo_observaciones', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('equipo_id')->constrained('usuarios')->restrictOnDelete();
            $table->foreignId('autor_id')->constrained('usuarios_sistema')->restrictOnDelete();
            $table->string('autor_nombre', 150);
            $table->string('categoria', 16);
            $table->text('comentario');
            $table->uuid('request_id')->unique();
            $table->timestamp('created_at', 6);
            $table->index(['equipo_id', 'id']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Las observaciones requieren recuperacion revisada; no se elimina el historial.');
    }
};
