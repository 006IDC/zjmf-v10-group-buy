<?php
// Exercise the packaged service and controller. SQLite adapter for these queries only.
namespace think\facade {
class Db {
    public static $pdo;
    public static function name($name){return new Query($name);}
    public static function transaction($cb){self::$pdo->beginTransaction();try{$a=$cb();self::$pdo->commit();return $a;}catch(\Throwable $e){self::$pdo->rollBack();throw $e;}}
}
class Query {
    private $t,$w=[];
    function __construct($t){$this->t=$t;}
    function whereIn($field,$vals){$this->w[]=$field.' IN ('.implode(',',array_map('intval',$vals)).')';return $this;}
    function count(){return count($this->select()->toArray());}
    function delete(){return Db::$pdo->exec('DELETE FROM'.$this->sql());}
    function lock($x){return $this;}
    function order(...$args){return $this;}
    function where($key,$op=null,$v=null){
        if($key instanceof \Closure){ // reservedLoss predicate for the zero-reserve test records
            $this->w[]="(status='success' OR (status='gathering' AND expire_time>".time()."))";
        }else{
            if(func_num_args()===2){$v=$op;$op='=';}
            $this->w[]=$key.' '.$op.' '.Db::$pdo->quote((string)$v);
        }
        return $this;
    }
    function sql(){return ' '.$this->t.($this->w?' WHERE '.implode(' AND ',$this->w):'');}
    function select(){return new Rows(Db::$pdo->query('SELECT * FROM'.$this->sql())->fetchAll(\PDO::FETCH_ASSOC));}
    function find($id=null){if($id)$this->where('id',$id);return $this->select()->toArray()[0]??null;}
    function column($a,$b){return array_column($this->select()->toArray(),null,$b);}
    function sum($k){return Db::$pdo->query("SELECT sum($k) FROM".$this->sql())->fetchColumn()?:0;}
    function update($vals){$p=[];foreach($vals as $k=>$v)$p[]=$k.'='.Db::$pdo->quote((string)$v);return Db::$pdo->exec('UPDATE '.$this->t.' SET '.implode(',',$p).($this->w?' WHERE '.implode(' AND ',$this->w):''));}
}
class Rows implements \IteratorAggregate {
    private $a;
    function __construct($a){$this->a=$a;}
    function toArray(){return $this->a;}
    function getIterator():\Traversable{return new \ArrayIterator($this->a);}
}
}
namespace app\event\controller {class PluginAdminBaseController {public $request;}}
namespace app\admin\model {class PluginModel {function checkPlugin(...$args){return true;}}}
namespace {
use think\facade\Db;
use addon\six_group_buy\model\GroupBuyService as Groups;
function json($r){return $r;}function lang($v){return $v;}function get_admin_id(){return 1;}function active_log(...$args){}
$root=getenv('SIX_PACKAGE_ROOT') ?: __DIR__.'/..';
require $root.'/lib/Money.php';
require $root.'/model/GroupBuyService.php';
$db=Db::$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE plugin(id INTEGER,module TEXT,name TEXT,config TEXT,update_time INTEGER);
INSERT INTO plugin VALUES(1,'addon','SixGroupBuy','{}',0);
CREATE TABLE product(id INTEGER, product_id INTEGER,hidden INTEGER,pay_type TEXT,price TEXT);
INSERT INTO product VALUES(7,0,0,'onetime','80');
CREATE TABLE addon_six_group_buy_group(id INTEGER,mode TEXT,status TEXT,product_id INTEGER,expire_time INTEGER,reserved_loss TEXT,update_time INTEGER);
CREATE TABLE addon_six_group_buy_member(group_id INTEGER,status TEXT,update_time INTEGER);
");
$bad=0;
function inspectResult($case,$ok,$out){global $bad;if(!$ok)$bad++;echo 'CHECK '.$case.' '.json_encode($out,JSON_UNESCAPED_UNICODE).' '.($ok?'PASS':'FAIL').PHP_EOL;}
$a=$b=Groups::settings();$a['normal_product_ids']=[7];
$first=Groups::saveSettings($a);inspectResult('group_first',$first['status']===200 && Groups::settings()['normal_product_ids']===[7],$first);
$db->exec("INSERT INTO addon_six_group_buy_group VALUES(1,'normal','gathering',7,2147483647,'0.00',0);INSERT INTO addon_six_group_buy_member VALUES(1,'joined',0)");
$b['claim_expire_minutes']=120;
$second=Groups::saveSettings($b);
$state=function() use($db){return [$db->query('SELECT status FROM addon_six_group_buy_group')->fetchColumn(),$db->query('SELECT status FROM addon_six_group_buy_member')->fetchColumn(),Groups::settings()['normal_product_ids']];};
inspectResult('group_old_tab',$second['status']===400 && $state()===['gathering','joined',[7]],[$second,$state()]);
$fresh=Groups::settings();$fresh['claim_expire_minutes']=120;$next=Groups::saveSettings($fresh);
inspectResult('group_refresh',$next['status']===200 && Groups::settings()['claim_expire_minutes']===120 && $state()===['gathering','joined',[7]],[$next,$state()]);
$fresh=Groups::settings();$fresh['normal_product_ids']=[];$removed=Groups::saveSettings($fresh);
inspectResult('group_intentional_remove',$removed['status']===200 && $removed['data']['expired_groups']===1 && $state()===['expired','expired',[]],[$removed,$state()]);
exit($bad);
}
