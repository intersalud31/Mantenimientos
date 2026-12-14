<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sgi_schedules', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->char('occurrence_key', 64)->unique();
            $table->foreignId('plan_id')->constrained('sgi_plans')->restrictOnDelete();
            $table->unsignedInteger('plan_version');
            $table->date('expected_start');
            $table->date('expected_end');
            $table->string('precision', 16);
            $table->date('scheduled_on');
            $table->unsignedInteger('quantity');
            $table->json('snapshot');
            $table->string('actor_reference', 120);
            $table->timestamp('created_at', 6);
            $table->index('scheduled_on');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La programación requiere recuperación revisada; no se elimina su historial automáticamente.');
    }
};
