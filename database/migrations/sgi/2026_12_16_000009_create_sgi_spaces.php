<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('sgi_spaces')) Schema::create('sgi_spaces', function (Blueprint $t): void {
            $t->id(); $t->string('name',160); $t->string('site',200)->default('');
            $t->string('name_key',160); $t->string('site_key',200);
            $t->boolean('active')->default(true); $t->unsignedInteger('version');
            $t->unique(['site_key','name_key']);
        });
        if (!Schema::hasColumn('sgi_elements','space_id')) Schema::table('sgi_elements', function (Blueprint $t): void {
            $t->foreignId('space_id')->nullable()->constrained('sgi_spaces')->restrictOnDelete();
        });
        if (!Schema::hasTable('sgi_space_operations')) Schema::create('sgi_space_operations', function (Blueprint $t): void {
            $t->uuid('request_id')->primary(); $t->string('action',32); $t->string('actor_reference',120);
            $t->char('payload_hash',64); $t->json('result'); $t->timestamp('created_at',6);
        });
        if (!Schema::hasTable('sgi_space_movements')) Schema::create('sgi_space_movements', function (Blueprint $t): void {
            $t->id(); $t->foreignId('element_id')->constrained('sgi_elements')->restrictOnDelete();
            $t->foreignId('from_space_id')->nullable()->constrained('sgi_spaces')->restrictOnDelete();
            $t->foreignId('to_space_id')->nullable()->constrained('sgi_spaces')->restrictOnDelete();
            $t->date('moved_on'); $t->text('reason'); $t->string('actor_reference',120);
            $t->uuid('request_id')->unique(); $t->timestamp('created_at',6);
            $t->index(['element_id','id']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La recuperación de espacios y movimientos requiere revisión; no se elimina el historial.');
    }
};
