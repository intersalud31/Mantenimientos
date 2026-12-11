<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sgi_activities', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->char('occurrence_key', 64)->unique();
            $table->string('plan_reference', 120);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('precision', 16);
            $table->unsignedInteger('original_quantity');
            $table->unsignedInteger('version')->default(0);
            $table->timestamp('created_at', 6);
        });
        Schema::create('sgi_quantity_events', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('activity_id')->constrained('sgi_activities')->restrictOnDelete();
            $table->unsignedInteger('sequence');
            $table->string('request_id', 100);
            $table->string('type', 16);
            $table->unsignedInteger('quantity')->nullable();
            $table->string('target_id', 100)->nullable();
            $table->json('dependencies');
            $table->text('reason');
            $table->string('actor_reference', 120);
            $table->timestamp('created_at', 6);
            $table->unique(['activity_id', 'sequence']);
            $table->unique(['activity_id', 'request_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sgi_quantity_events');
        Schema::dropIfExists('sgi_activities');
    }
};
