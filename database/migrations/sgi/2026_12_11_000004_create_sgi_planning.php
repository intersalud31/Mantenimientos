<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sgi_elements', function (Blueprint $t) {
            $t->engine = 'InnoDB'; $t->id(); $t->string('name', 160);
            $t->string('code', 100)->nullable(); $t->string('mode', 20);
            $t->unsignedInteger('quantity'); $t->boolean('active'); $t->unsignedInteger('version');
        });
        Schema::create('sgi_plans', function (Blueprint $t) {
            $t->engine = 'InnoDB'; $t->id();
            $t->foreignId('element_id')->constrained('sgi_elements')->restrictOnDelete();
            $t->string('intervention', 120); $t->string('responsible', 160);
            $t->unsignedInteger('quantity'); $t->date('anchor'); $t->date('until')->nullable();
            $t->json('rule'); $t->string('document_policy', 24);
            $t->boolean('active'); $t->unsignedInteger('version');
        });
        Schema::create('sgi_proposals', function (Blueprint $t) {
            $t->engine = 'InnoDB'; $t->uuid('id')->primary(); $t->unsignedSmallInteger('year');
            $t->char('source_hash', 64); $t->json('rows'); $t->unsignedInteger('version');
            $t->string('status', 20); $t->string('actor_reference', 120);
            $t->timestamp('created_at', 6); $t->timestamp('confirmed_at', 6)->nullable();
        });
        Schema::create('sgi_activity_context', function (Blueprint $t) {
            $t->engine = 'InnoDB';
            $t->foreignId('activity_id')->primary()->constrained('sgi_activities')->restrictOnDelete();
            $t->foreignId('plan_id')->constrained('sgi_plans')->restrictOnDelete();
            $t->foreignUuid('proposal_id')->constrained('sgi_proposals')->restrictOnDelete();
            $t->json('snapshot'); $t->date('scheduled_start'); $t->date('scheduled_end');
            $t->index(['scheduled_start', 'scheduled_end']);
        });
        Schema::create('sgi_planning_audit', function (Blueprint $t) {
            $t->engine = 'InnoDB'; $t->id(); $t->string('action', 32);
            $t->string('subject', 120); $t->string('actor_reference', 120);
            $t->json('before_state')->nullable(); $t->json('after_state');
            $t->text('reason'); $t->timestamp('created_at', 6);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Planning history requires reviewed recovery, not automatic rollback.');
    }
};
