<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // MariaDB commits DDL per statement. Allow resuming if the second table fails.
        foreach (['sgi_elements'=>['area_process'=>160,'location'=>200],
            'sgi_plans'=>['responsible_process'=>160,'provider_personnel'=>200]] as $table=>$columns) {
            $missing=array_filter($columns,fn ($length,$column)=>!Schema::hasColumn($table,$column),ARRAY_FILTER_USE_BOTH);
            if ($missing) Schema::table($table,function (Blueprint $t) use ($missing) {
                foreach ($missing as $column=>$length) $t->string($column,$length)->nullable();
            });
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Schedule metadata requires reviewed recovery, not destructive rollback.');
    }
};
