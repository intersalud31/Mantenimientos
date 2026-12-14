<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sgi_executions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('schedule_id')->unique()->constrained('sgi_schedules')->restrictOnDelete();
            $table->date('executed_on');
            $table->string('performed_by', 160);
            $table->text('observations')->nullable();
            $table->string('evidence_path', 255)->nullable();
            $table->unsignedInteger('quantity');
            $table->string('actor_reference', 120);
            $table->timestamp('created_at', 6);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La ejecución y su evidencia requieren recuperación revisada.');
    }
};
