<?php

namespace think\facade {
    class Db
    {
        public static $rows = [];
        public static $reads = [];

        public static function transaction($callback) { return $callback(); }
        public static function name($table)
        {
            self::$reads[] = $table;
            return new Query($table);
        }
    }

    class Query
    {
        private $table;
        private $conditions = [];
        public function __construct($table) { $this->table = $table; }
        public function where($column, $value, $third = null)
        {
            $this->conditions[$column] = $third === null ? ['=', $value] : [$value, $third];
            return $this;
        }
        public function lock($enabled) { return $this; }
        public function order($field, $direction) { return $this; }
        public function select() { return $this; }
        private function matches($row)
        {
            foreach ($this->conditions as $column => $condition) {
                list($operator, $value) = $condition;
                if (!array_key_exists($column, $row)) return false;
                if ($operator === '=' && (string) $row[$column] !== (string) $value) return false;
                if ($operator === '<=' && !($row[$column] <= $value)) return false;
            }
            return true;
        }
        public function toArray()
        {
            return array_values(array_filter(Db::$rows[$this->table] ?? [], function ($row) { return $this->matches($row); }));
        }
        public function find($id = null) { return $this->toArray()[0] ?? null; }
        public function column($field) { return array_column($this->toArray(), $field); }
        public function count() { return count($this->toArray()); }
        public function sum($field) { return array_sum(array_column($this->toArray(), $field)); }
        public function update($values)
        {
            foreach (Db::$rows[$this->table] as &$row) {
                if ($this->matches($row)) $row = array_merge($row, $values);
            }
        }
    }
}

namespace app\common\model {
    class ProductModel
    {
        public function productCalculatePrice($input)
        {
            return ['status' => 200, 'data' => ['price' => '19.99', 'price_total' => '19.99']];
        }
    }
    class OrderItemModel
    {
        public static function where($field, $value) { return \think\facade\Db::name('order_item')->where($field, $value); }
    }
    class HostModel
    {
        public static function where($field, $value) { return \think\facade\Db::name('host')->where($field, $value); }
    }
}

namespace app\home\model {
    class CartModel
    {
        public static $row = ['product_id' => 3, 'qty' => 1];
        public function indexCart() { return ['list' => [self::$row]]; }
        public function settle($positions, $context, $options)
        {
            if ($positions !== [0] || $options !== ['positions' => [0]]) throw new \RuntimeException('Wrong cart position');
            \think\facade\Db::$rows['order'] = [['id' => 42, 'client_id' => 7, 'type' => 'new',
                'status' => 'Unpaid', 'amount' => '19.99', 'amount_unpaid' => '19.99',
                'credit' => '0.00', 'refund_amount' => '0.00', 'pay_time' => 0, 'is_recycle' => 0]];
            \think\facade\Db::$rows['order_item'] = [['id' => 17, 'order_id' => 42, 'type' => 'host',
                'product_id' => 3, 'host_id' => 19, 'amount' => '19.99']];
            foreach ($GLOBALS['registered_hooks']['after_order_create'] as $callback) {
                $callback(['id' => 42, 'customfield' => $context]);
            }
            return ['status' => 200, 'data' => ['order_id' => 42,
                'amount' => \think\facade\Db::$rows['order'][0]['amount']]];
        }
    }
}

namespace {
    use addon\community_group_buy\model\GroupBuyService;
    use think\facade\Db;

    require __DIR__ . '/native_models.php';
    require dirname(__DIR__) . '/lib/Money.php';
    require dirname(__DIR__) . '/model/GroupBuyService.php';

    function get_client_id($origin = true) { return 7; }
    function active_log() {}
    function add_hook($name, $callback) { $GLOBALS['registered_hooks'][$name][] = $callback; }
    function fixture($status = 'Cancelled', $expire = null)
    {
        Db::$reads = [];
        Db::$rows = [
            'addon_community_group_buy_group' => [['id' => 3, 'product_id' => 3, 'mode' => 'normal',
                'price_rate_bps' => 9000, 'status' => 'success', 'reserved_loss' => '0.00']],
            'addon_community_group_buy_member' => [['id' => 5, 'order_id' => 42, 'group_id' => 3,
                'client_id' => 7, 'status' => 'locked', 'expire_time' => $expire ?? time() + 3600,
                'reserved_loss' => '0.00', 'final_amount' => '8.00']],
            'order' => [['id' => 42, 'status' => $status, 'client_id' => 7, 'type' => 'new',
                'credit' => '0.00', 'refund_amount' => '0.00', 'pay_time' => 0,
                'is_recycle' => 0, 'amount' => '8.00']],
            'order_tmp' => [], 'transaction' => [],
        ];
    }
    function assertState($expected, $orderId = null)
    {
        $member = Db::$rows['addon_community_group_buy_member'][0];
        if ($member['status'] !== $expected || ($orderId !== null && (int) $member['order_id'] !== $orderId)) {
            throw new \RuntimeException('Unexpected member state: ' . json_encode($member));
        }
        foreach (Db::$reads as $table) {
            if (strpos($table, 'promo_code') !== false || $table === 'plugin') {
                throw new \RuntimeException('Order reconciliation read another plugin: ' . $table);
            }
        }
    }

    fixture(); GroupBuyService::syncOrder(42); GroupBuyService::syncOrder(42); assertState('issued', 0);
    fixture('Cancelled', time() - 1); GroupBuyService::syncOrder(42); assertState('expired', 0);
    fixture('Paid'); GroupBuyService::syncOrder(42); assertState('used', 42);
    fixture('Unpaid'); GroupBuyService::syncOrder(42); assertState('locked', 42);
    fixture('Refunded'); GroupBuyService::syncOrder(42); assertState('refunded', 42);
    fixture('Paid'); Db::$rows['order'][0]['refund_amount'] = '1.00';
    GroupBuyService::syncOrder(42); assertState('refunded', 42);

    foreach (['client_id' => 8, 'type' => 'renew', 'is_recycle' => 1] as $field => $value) {
        fixture(); Db::$rows['order'][0][$field] = $value;
        GroupBuyService::syncOrder(42); assertState('locked', 42);
    }
    foreach (['credit' => '1.00', 'status' => 'WaitReview'] as $field => $value) {
        fixture(); Db::$rows['order'][0][$field] = $value;
        GroupBuyService::syncOrder(42); assertState('locked', 42);
    }
    foreach (['order_tmp', 'transaction'] as $table) {
        fixture(); Db::$rows[$table] = [['order_id' => 42]];
        GroupBuyService::syncOrder(42); assertState('locked', 42);
    }
    fixture(); Db::$rows['order'][0]['pay_time'] = 100;
    GroupBuyService::syncOrder(42); assertState('used', 42);

    foreach ([['status' => 'Unpaid', 'expected' => 'issued'], ['status' => 'Paid', 'expected' => 'used'],
        ['status' => 'Refunded', 'expected' => 'refunded']] as $scenario) {
        fixture(); $snapshot = Db::$rows['order'][0]; $snapshot['status'] = $scenario['status'];
        Db::$rows['order'] = [];
        GroupBuyService::syncOrder(42, $snapshot);
        assertState($scenario['expected'], $scenario['expected'] === 'issued' ? 0 : 42);
    }
    fixture('Cancelled', time() - 1); Db::$rows['order'] = [];
    GroupBuyService::syncOrder(42); assertState('unverified', 42);

    fixture();
    Db::$rows['addon_community_group_buy_group'][0]['status'] = 'gathering';
    Db::$rows['addon_community_group_buy_group'][0]['target_size'] = 1;
    $member = &Db::$rows['addon_community_group_buy_member'][0];
    $member['status'] = 'joined'; $member['order_id'] = 0;
    unset($member);
    $method = new \ReflectionMethod(GroupBuyService::class, 'completeGroup');
    if (PHP_VERSION_ID < 80100) $method->setAccessible(true);
    $method->invoke(null, Db::$rows['addon_community_group_buy_group'][0], ['claim_expire_minutes' => 60], time());
    assertState('issued', 0);
    if (Db::$rows['addon_community_group_buy_group'][0]['status'] !== 'success') {
        throw new \RuntimeException('Group did not complete');
    }
    Db::$rows['addon_community_group_buy_group'][0]['group_no'] = 'TEST-GROUP';
    Db::$rows['host'] = [['id' => 19, 'order_id' => 42, 'client_id' => 7,
        'product_id' => 3, 'is_sub' => 0, 'first_payment_amount' => '17.99']];
    $quote = GroupBuyService::quote(5)['list'][0];
    $placed = GroupBuyService::checkout(5, 0, $quote['version']);
    if ($placed !== ['order_id' => 42, 'amount' => '17.99']) throw new \RuntimeException('Native checkout failed');
    assertState('locked', 42);
    if (Db::$rows['order'][0]['amount'] !== '17.99' || Db::$rows['order_item'][0]['amount'] !== '17.99') {
        throw new \RuntimeException('Native order amount was not updated');
    }
    Db::$rows['order'][0]['status'] = 'Cancelled';
    GroupBuyService::syncOrder(42);
    assertState('issued', 0);
    echo "release_order_test: OK\n";
}
