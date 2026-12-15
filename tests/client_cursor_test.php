<?php

namespace think\facade {
    class Db
    {
        public static $memberIds = [];
        public static function name($table) { return new MemberQuery($table); }
    }

    class MemberQuery
    {
        private $table;
        private $before = PHP_INT_MAX;
        private $offset = 0;
        private $limit = 100;
        public function __construct($table) { $this->table = $table; }
        public function alias($alias) { return $this; }
        public function leftJoin($table, $on) { return $this; }
        public function field($fields) { return $this; }
        public function order($field, $direction) { return $this; }
        public function where($field, $operator, $value = null) {
            if ($field === 'm.id' && $operator === '<') $this->before = (int) $value;
            return $this;
        }
        public function count() { return count(Db::$memberIds); }
        public function limit($offset, $limit) { $this->offset = $offset; $this->limit = $limit; return $this; }
        public function select() { return $this; }
        public function toArray() {
            if ($this->table !== 'addon_community_group_buy_member') throw new \RuntimeException('Unexpected query');
            $ids = array_slice(array_values(array_filter(Db::$memberIds, function ($id) {
                return $id < $this->before;
            })), $this->offset, $this->limit);
            return array_map(function ($id) {
                return ['id' => $id, 'group_no' => 'GB-' . $id, 'product_id' => 1, 'product_name' => '基础款',
                    'mode' => 'normal', 'target_size' => 3, 'joined_count' => 1, 'status' => 'joined',
                    'group_status' => 'gathering', 'group_expire_time' => time() + 3600,
                    'claim_expire_time' => 0, 'expire_time' => time() + 3600, 'price_rate_bps' => 9000];
            }, $ids);
        }
    }
}

namespace {
    function get_client_id() { return 7; }
    require dirname(__DIR__) . '/lib/Money.php';
    require dirname(__DIR__) . '/model/GroupBuyService.php';
    $service = \addon\community_group_buy\model\GroupBuyService::class;
    \think\facade\Db::$memberIds = range(40, 1);
    $first = $service::memberships();
    if (count($first['list']) !== 20 || !$first['has_more'] || $first['list'][19]['member_id'] !== 21) {
        throw new \RuntimeException('First member page is wrong');
    }
    array_unshift(\think\facade\Db::$memberIds, 41);
    $second = $service::memberships(['before_id' => 21]);
    if (count($second['list']) !== 20 || $second['has_more'] || $second['list'][0]['member_id'] !== 20
        || $second['list'][19]['member_id'] !== 1) {
        throw new \RuntimeException('Member cursor skipped or repeated a record after insertion');
    }
    $result = new \ReflectionMethod($service, 'groupResult');
    if (PHP_VERSION_ID < 80100) $result->setAccessible(true);
    $expired = $result->invoke(null, ['id' => 1, 'status' => 'gathering', 'expire_time' => time() - 1,
        'joined_count' => 2, 'target_size' => 3]);
    $success = $result->invoke(null, ['id' => 2, 'status' => 'success', 'expire_time' => time() - 1,
        'joined_count' => 3, 'target_size' => 3]);
    if ($expired['status'] !== 'expired' || empty($expired['replayed']) || $success['status'] !== 'success') {
        throw new \RuntimeException('Replay must report the actual group state');
    }
    echo "client_cursor_test: OK\n";
}
