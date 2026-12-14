<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sgi_element_notes', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('element_id')->constrained('sgi_elements')->restrictOnDelete();
            $table->uuid('request_id')->unique();
            $table->string('category', 20);
            $table->text('body');
            $table->string('actor_reference', 120);
            $table->string('actor_name', 160);
            $table->timestamp('created_at', 6);
            $table->index(['element_id', 'created_at', 'id']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('El historial de observaciones requiere una recuperacion revisada.');
    }
};
