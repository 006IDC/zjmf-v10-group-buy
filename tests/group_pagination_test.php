<?php

namespace think\facade {
    class Db
    {
        public static function name($table)
        {
            if ($table !== 'addon_community_group_buy_group') {
                throw new \RuntimeException('unexpected table ' . $table);
            }
            return new GroupQuery();
        }
    }

    class GroupQuery
    {
        private $offset = 0;
        private $limit = 501;

        public function alias($alias) { return $this; }
        public function leftJoin($table, $on) { return $this; }
        public function field($fields) { return $this; }
        public function order($field, $direction) { return $this; }
        public function count() { return 501; }
        public function limit($offset, $limit)
        {
            $this->offset = $offset;
            $this->limit = $limit;
            return $this;
        }
        public function select()
        {
            $list = [];
            for ($i = $this->offset; $i < min(501, $this->offset + $this->limit); $i++) {
                $list[] = [
                    'id' => 501 - $i, 'group_no' => 'GB-' . (501 - $i), 'product_id' => 1,
                    'mode' => 'normal', 'target_size' => 3, 'joined_count' => 1,
                    'status' => 'success', 'price_rate_bps' => 9000,
                ];
            }
            return new GroupResult($list);
        }
    }

    class GroupResult
    {
        private $list;
        public function __construct($list) { $this->list = $list; }
        public function toArray() { return $this->list; }
    }
}

namespace {
    require dirname(__DIR__) . '/lib/Money.php';
    require dirname(__DIR__) . '/model/GroupBuyService.php';

    $page = \addon\community_group_buy\model\GroupBuyService::groups(['page' => 11]);
    if ($page['count'] !== 501 || $page['page'] !== 11 || $page['limit'] !== 50
        || count($page['list']) !== 1 || $page['list'][0]['id'] !== 1) {
        throw new \RuntimeException('第 501 条拼团记录不可达');
    }
    echo "group_pagination_test: OK\n";
}
