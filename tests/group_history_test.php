<?php
// Exercise the public history endpoints with a missing PromoCode installation.
namespace think\facade {
    class Db {
        public static $group;
        public static $member;
        public function join($table, $on) { return $this; }
        public function column($field) { return []; }
        public static function name($table) { return new self; }
        public function alias($alias) { return $this; }
        public function leftJoin($table, $on) {
            if (strpos($table, 'addon_promo_code') === 0) throw new \RuntimeException('Unexpected coupon dependency');
            return $this;
        }
        private $matches = true;
        public function where($key, $value) {
            if (in_array($key, ['m.id', 'm.client_id'], true) && isset(self::$member[substr($key, 2)])
                && self::$member[substr($key, 2)] != $value) $this->matches = false;
            return $this;
        }
        public function field($field) { return $this; }
        public function order($key, $direction) { return $this; }
        public function limit($offset, $limit) { return $this; }
        public function count() { return 1; }
        public function find() { return self::$group; }
        public function select() { return $this; }
        public function toArray() {
            if (!$this->matches) return [];
            return [self::$member + ['group_status'=>self::$group['status'],
                'group_expire_time'=>self::$group['expire_time']] + self::$group];
        }
    }
}
namespace {
    use addon\community_group_buy\model\GroupBuyService;
    use think\facade\Db;
    function get_client_id() { return 7; }
    require dirname(__DIR__) . '/lib/Money.php';
    require dirname(__DIR__) . '/model/GroupBuyService.php';

    Db::$group = ['id'=>1,'group_no'=>'A','mode'=>'normal','product_id'=>1,'price_rate_bps'=>9000,
        'target_size'=>3,'joined_count'=>1,'expire_time'=>time()-1,'claim_expire_time'=>time()-1];
    foreach (['joined'=>'expired','issued'=>'expired','locked'=>'locked','used'=>'used'] as $state=>$expected) {
        Db::$group['status'] = $state === 'joined' ? 'gathering' : 'success';
        Db::$member = ['status'=>$state, 'expire_time'=>time()-1];
        $detail = GroupBuyService::groupDetail(1);
        $mine = GroupBuyService::memberships()['list'][0];
        if ($detail['members'][0]['status'] !== $expected || $mine['status'] !== $expected
            || $mine['group_status'] !== $detail['status']
            || ($state === 'joined' && $detail['status'] !== 'expired')) {
            throw new RuntimeException('inconsistent status for '.$state);
        }
    }

    $lifetime = new \ReflectionMethod(GroupBuyService::class, 'assertSubsidyLifetime');
    if (PHP_VERSION_ID < 80100) $lifetime->setAccessible(true);
    $lifetime->invoke(null, 7, 2);
    Db::$member = ['id'=>30, 'client_id'=>7, 'order_id'=>93, 'status'=>'locked', 'expire_time'=>time()+60];
    if ((GroupBuyService::memberships(['member_id'=>30])['list'][0]['order_id'] ?? null) !== 93
        || GroupBuyService::memberships(['member_id'=>31])['list']) {
        throw new RuntimeException('Result lookup must match the selected membership');
    }
    Db::$member['client_id'] = 8;
    if (GroupBuyService::memberships(['member_id'=>30])['list']) throw new RuntimeException('Wrong owner');
    echo "group history independent: OK\n";
}
