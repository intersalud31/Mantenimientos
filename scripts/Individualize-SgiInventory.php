<?php

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

if (!in_array($argv[1] ?? '', ['--check', '--apply'], true)) throw new RuntimeException('Use --check or --apply.');
$db=DB::connection();
if ($db->getDatabaseName()!=='mantenimientos_ti_sgi' || $db->getConfig('host')!=='db') throw new RuntimeException('Unexpected target.');
$apply=$argv[1]==='--apply';
$db->transaction(function () use ($db,$apply) {
    $groups=$db->table('sgi_elements')->where('mode','quantity')->where('active',1)->orderBy('id')->lockForUpdate()->get();
    if ($groups->count()!==11 || (int)$groups->sum('quantity')!==55) throw new RuntimeException('Inventory changed; review before proceeding.');
    $before=(int)$db->table('sgi_elements')->where('active',1)->where('mode','<>','space')->sum('quantity');
    $plans=$db->table('sgi_plans')->orderBy('id')->get()->toJson();
    foreach ($groups as $group) {
        if ($group->code) throw new RuntimeException('A group has a physical code; manual review required.');
        if (!$apply) continue;
        $ids=[];
        for ($i=0;$i<(int)$group->quantity;$i++) {
            $ids[]=$db->table('sgi_elements')->insertGetId([
                'name'=>$group->name,'code'=>null,'mode'=>'individual','quantity'=>1,'active'=>1,'version'=>1,
                'area_process'=>$group->area_process,'location'=>$group->location,'space_id'=>$group->space_id,
            ]);
        }
        $db->table('sgi_elements')->where('id',$group->id)->update(['active'=>0,'version'=>(int)$group->version+1]);
        $db->table('sgi_planning_audit')->insert([
            'action'=>'inventory.individualized','subject'=>(string)$group->id,'actor_reference'=>'maintenance:individualize-sgi-inventory',
            'before_state'=>json_encode($group,JSON_THROW_ON_ERROR),
            'after_state'=>json_encode(['active'=>0,'individual_element_ids'=>$ids],JSON_THROW_ON_ERROR),
            'reason'=>'Individualizacion de inventario autorizada; planes conservados en el conjunto original.','created_at'=>now(),
        ]);
    }
    if ($apply && ($before!==(int)$db->table('sgi_elements')->where('active',1)->where('mode','<>','space')->sum('quantity')
        || $plans!==$db->table('sgi_plans')->orderBy('id')->get()->toJson())) throw new RuntimeException('Integrity mismatch.');
    echo $apply ? "Created 55 individual assets; archived 11 groups; physical total and plans preserved.\n" : "Verified 11 groups / 55 units.\n";
});
