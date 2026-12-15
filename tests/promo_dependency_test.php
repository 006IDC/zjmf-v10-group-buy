<?php
// Exercise the real quote and confirmation guards without loading any optional plugin.
namespace app\home\model {
    class CartModel
    {
        public static $rows;
        public function indexCart() { return ['list' => self::$rows]; }
    }
}
namespace app\common\model {
    class ProductModel
    {
        public static $original = '19.99';
        public static $current = '19.99';
        public function productCalculatePrice($input)
        {
            return ['status' => 200, 'data' => ['price' => self::$original, 'price_total' => self::$current]];
        }
    }
}
namespace think\facade {
    class Db
    {
        public static $member;
        public static $group;
        private $row;
        public static function transaction($action) { return $action(); }
        public static function name($table)
        {
            $query = new self;
            if ($table === 'addon_community_group_buy_member') $query->row = self::$member;
            elseif ($table === 'addon_community_group_buy_group') $query->row = self::$group;
            else throw new \RuntimeException('Unexpected dependency: ' . $table);
            return $query;
        }
        public function where($field, $value)
        {
            if ($this->row && $this->row[$field] !== $value) $this->row = null;
            return $this;
        }
        public function lock($flag) { return $this; }
        public function find() { return $this->row; }
    }
}
namespace {
    use addon\community_group_buy\model\GroupBuyService as Service;
    use app\home\model\CartModel;
    use app\common\model\ProductModel;
    use think\facade\Db;
    require dirname(__DIR__) . '/lib/Money.php';
    require dirname(__DIR__) . '/model/GroupBuyService.php';
    function get_client_id($origin = true) { return 7; }
    function mustReject($action) {
        try { $action(); } catch (DomainException $e) { return; }
        throw new RuntimeException('Invalid confirmation accepted');
    }
    Db::$member = ['id'=>1, 'client_id'=>7, 'status'=>'issued',
        'group_id'=>2, 'expire_time'=>time()+60];
    Db::$group = ['id'=>2, 'product_id'=>3, 'status'=>'success', 'mode'=>'normal', 'price_rate_bps'=>9000];
    $row = ['product_id'=>3, 'qty'=>1];
    CartModel::$rows = [$row, ['qty'=>2]+$row, ['product_id'=>4]+$row, ['customfield'=>['promo_code'=>'SAVE']]+$row];
    ProductModel::$original = ProductModel::$current = '0.01';
    if ((Service::quote(1)['list'][0]['amount'] ?? null) !== '0.00') throw new RuntimeException('Cent quote lost');
    ProductModel::$current = '0.00';
    if (!isset(Service::quote(1)['list'][0]['reason'])) throw new RuntimeException('Already free offer accepted');
    ProductModel::$original = ProductModel::$current = '0.00';
    if (!isset(Service::quote(1)['list'][0]['reason'])) throw new RuntimeException('Free base accepted');
    ProductModel::$original = ProductModel::$current = '19.99';
    $quotes = Service::quote(1)['list'];
    if (count($quotes) !== 3 || $quotes[0]['amount'] !== '17.99' || !isset($quotes[1]['reason'], $quotes[2]['reason'])) {
        throw new RuntimeException('Unexpected cart eligibility');
    }
    $confirm = function () use ($quotes) { Service::checkout(1, 0, $quotes[0]['version']); };
    CartModel::$rows[0]['config_options'] = ['cycle'=>'monthly'];
    mustReject($confirm);
    CartModel::$rows[0] = $row;
    ProductModel::$current = '15.00';
    mustReject($confirm);
    if (Service::quote(1)['list'][0]['amount'] !== '15.00') throw new RuntimeException('Better offer lost');
    Db::$group['mode'] = 'subsidy';
    Db::$group['subsidy_reference_price'] = '19.99';
    if (Service::quote(1)['list'][0]['amount'] !== '0.10') throw new RuntimeException('Subsidy price');
    Db::$group['subsidy_reference_price'] = '19.98';
    if (!isset(Service::quote(1)['list'][0]['reason'])) throw new RuntimeException('Over-budget configuration');
    foreach (['client_id'=>8, 'status'=>'locked', 'expire_time'=>time()-1] as $key=>$value) {
        $old = Db::$member[$key];
        Db::$member[$key] = $value;
        mustReject(function () { Service::quote(1); });
        Db::$member[$key] = $old;
    }
    echo "PASS standalone quotes, cart changes, price changes, ownership boundaries\n";
}
