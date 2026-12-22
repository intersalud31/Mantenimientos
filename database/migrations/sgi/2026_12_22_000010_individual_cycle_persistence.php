<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sgi_executions', function (Blueprint $table) {
            $table->timestamp('reversed_at', 6)->nullable();
            $table->index('schedule_id', 'sgi_execution_schedule_lookup');
        });
        // NULL values do not collide in a MariaDB unique index. Existing rows
        // remain active, so this can be installed before removing the old key.
        DB::statement('ALTER TABLE sgi_executions ADD active_schedule_id BIGINT UNSIGNED AS (IF(reversed_at IS NULL, schedule_id, NULL)) PERSISTENT, ADD UNIQUE KEY sgi_one_active_execution (active_schedule_id)');
        Schema::table('sgi_executions', function (Blueprint $table) {
            $table->dropUnique('sgi_executions_schedule_id_unique');
        });
        Schema::create('sgi_cycle_origins', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->foreignId('schedule_id')->primary()->constrained('sgi_schedules')->restrictOnDelete();
            $table->foreignId('origin_execution_id')->nullable()->constrained('sgi_executions')->restrictOnDelete();
        });
        Schema::create('sgi_execution_reversals', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('execution_id')->unique()->constrained('sgi_executions')->restrictOnDelete();
            $table->date('reversed_on');
            $table->text('reason');
            $table->string('actor_reference', 120);
            $table->timestamp('created_at', 6);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('El historial de ciclos requiere recuperación revisada.');
    }
};
