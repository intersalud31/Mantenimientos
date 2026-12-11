<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sgi_memberships', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->unsignedBigInteger('user_id')->primary();
            $table->string('role', 32);
            $table->boolean('active')->default(false);
            $table->timestamps();
        });
        Schema::create('sgi_access_audit', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('subject_id');
            $table->string('actor_reference', 120);
            $table->json('before_state')->nullable();
            $table->json('after_state');
            $table->text('reason');
            $table->timestamp('created_at', 6);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('sgi_access_audit');
        Schema::dropIfExists('sgi_memberships');
    }
};
