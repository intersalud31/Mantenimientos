<?php
require dirname(__DIR__, 3).'/vendor/autoload.php';
use Illuminate\Database\Capsule\Manager;
use App\Models\User;
use App\Security\Sgi\SgiAccess;
use App\Security\Sgi\RoleAdministration;
if(getenv('SGI_TEST_DATABASE')!=='sgi_persistence_test') exit(90);
$c=new Manager();$c->addConnection(['driver'=>'mysql','host'=>'sgi-persistence-test-db','database'=>'sgi_persistence_test','username'=>'root','password'=>'isolated-test','charset'=>'utf8mb4','prefix'=>'']);$db=$c->getConnection();
$guard=new Illuminate\Auth\TokenGuard(new Illuminate\Auth\EloquentUserProvider(new Illuminate\Hashing\BcryptHasher(),User::class),Illuminate\Http\Request::create('/'));
$u=new User();$u->id=1;$guard->setUser($u);
echo $db->selectOne('SELECT CONNECTION_ID() AS id')->id."\n";flush();
(new RoleAdministration($db,new SgiAccess($db)))->change($guard,'assign',['user_id'=>2,'roles'=>[]],'Concurrent revocation');
echo "revoked\n";
