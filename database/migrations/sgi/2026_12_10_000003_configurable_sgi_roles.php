<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Earlier access schema was never deployed here. Preserve any existing grants explicitly.
        Schema::create('sgi_roles', function (Blueprint $t) {
            $t->engine = 'InnoDB'; $t->id(); $t->string('name', 100)->unique();
        });
        Schema::create('sgi_role_permissions', function (Blueprint $t) {
            $t->engine = 'InnoDB'; $t->foreignId('role_id')->constrained('sgi_roles')->restrictOnDelete();
            $t->string('permission', 80); $t->primary(['role_id', 'permission']);
        });
        Schema::create('sgi_user_roles', function (Blueprint $t) {
            $t->engine = 'InnoDB'; $t->unsignedBigInteger('user_id');
            $t->foreignId('role_id')->constrained('sgi_roles')->restrictOnDelete();
            $t->primary(['user_id', 'role_id']);
        });
        Schema::create('sgi_security_state', function (Blueprint $t) {
            $t->engine = 'InnoDB'; $t->unsignedInteger('id')->primary(); $t->boolean('bootstrapped')->default(false);
        });
        DB::table('sgi_security_state')->insert(['id'=>1, 'bootstrapped'=>false]);
        foreach (DB::table('sgi_memberships')->where('active', true)->get() as $membership) {
            $presets = [
                'reader'=>['sgi.access','sgi.read'],
                'operator'=>['sgi.access','sgi.read','sgi.execute'],
                'supervisor'=>['sgi.access','sgi.read','sgi.execute','sgi.plan','sgi.expand','sgi.cancel','sgi.reverse'],
            ];
            if (!isset($presets[$membership->role])) continue; // Unknown roles remain denied.
            $id = DB::table('sgi_roles')->where('name', $membership->role)->value('id');
            if (!$id) {
                $id = DB::table('sgi_roles')->insertGetId(['name'=>$membership->role]);
                foreach ($presets[$membership->role] as $key) DB::table('sgi_role_permissions')->insert(['role_id'=>$id,'permission'=>$key]);
            }
            DB::table('sgi_user_roles')->insert(['user_id'=>$membership->user_id,'role_id'=>$id]);
        }
    }
    public function down(): void
    {
        // Automatic rollback would reactivate stale legacy memberships. Require reviewed recovery.
        throw new RuntimeException('Security migration requires explicit reviewed recovery; automatic rollback is disabled.');
    }
};
