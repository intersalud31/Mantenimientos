<?php
require '/var/www/html/vendor/autoload.php';$app=require '/var/www/html/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$result=[];foreach(Illuminate\Support\Facades\DB::table('mantenimientos')->whereNotNull('evidencia_pdf')->get(['id','evidencia_pdf']) as $row){if(trim($row->evidencia_pdf)==='')continue;if(!is_file(storage_path('app/public/'.ltrim($row->evidencia_pdf,'/'))))$result[]=['mantenimiento_id'=>$row->id,'ruta_relativa'=>$row->evidencia_pdf];}
echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
