<?php

namespace addon\community_group_buy;

use addon\community_group_buy\model\GroupBuyService;
use app\common\lib\Plugin;
use think\facade\Db;

/**
 * 商品拼团。
 *
 * 公有方法只保留 V10 生命周期与真实 Hook，避免内部方法被注册为 Hook。
 */
class CommunityGroupBuy extends Plugin
{
    public $info = [
        'name' => 'CommunityGroupBuy',
        'title' => '商品拼团',
        'description' => '用户自助选商品发起3人、5人、10人团，支持白名单内10人全0.1元基础款，只优惠首次开通。',
        'author' => '006IDC',
        'version' => '1.0.0',
    ];

    public function install()
    {
        $this->migrate();
        return true;
    }

    // 2.x 的事件、导航和权限定义未变，升级保留 V10 注册和站点自定义设置。
    public function upgrade()
    {
        $this->migrate();
        return true;
    }

    public function uninstall()
    {
        // 团购、补贴和订单归因属于财务审计数据，默认保留。
        return true;
    }

    public function orderPaid($param)
    {
        return GroupBuyService::syncOrder((int) ($param['id'] ?? 0));
    }

    public function afterOrderRefund($param)
    {
        return GroupBuyService::syncOrder((int) ($param['id'] ?? 0));
    }

    public function afterOrderCancel($param)
    {
        return GroupBuyService::syncOrder((int) ($param['id'] ?? 0));
    }

    public function afterOrderDeleteBeforeCommit($param)
    {
        foreach ($param['orders'] ?? [] as $order) {
            GroupBuyService::syncOrder((int) $order['id'], $order);
        }
        return true;
    }

    public function minuteCron($param = [])
    {
        GroupBuyService::reconcileOrders();
        GroupBuyService::expireDueRows();
        return true;
    }

    private function migrate()
    {
        $prefix = $this->dbPrefix();
        foreach ($this->installSql($prefix) as $sql) {
            Db::execute($sql);
        }
    }

    private function dbPrefix()
    {
        foreach (['database.prefix', 'database.connections.mysql.prefix'] as $key) {
            try {
                $prefix = (string) config($key);
                if ($prefix !== '') {
                    return $prefix;
                }
            } catch (\Throwable $e) {
            }
        }
        try {
            $config = Db::getConfig();
            if (is_array($config) && !empty($config['prefix'])) {
                return (string) $config['prefix'];
            }
        } catch (\Throwable $e) {
        }
        return 'idcsmart_';
    }

    private function installSql($prefix)
    {
        $p = str_replace('`', '', (string) $prefix);
        return [
            "CREATE TABLE IF NOT EXISTS `{$p}addon_community_group_buy_group` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT '记录编号',
  `group_no` varchar(40) NOT NULL DEFAULT '' COMMENT '团号',
  `request_key` varchar(96) NULL DEFAULT NULL COMMENT '请求去重标识',
  `leader_client_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '团长客户编号',
  `product_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '商品编号',
  `mode` varchar(16) NOT NULL DEFAULT 'normal' COMMENT '拼团方式',
  `target_size` tinyint(3) unsigned NOT NULL DEFAULT 3 COMMENT '成团人数',
  `joined_count` tinyint(3) unsigned NOT NULL DEFAULT 0 COMMENT '已参团人数',
  `price_rate_bps` smallint(5) unsigned NOT NULL DEFAULT 9000 COMMENT '普通团实付比例',
  `cost_rate_bps` smallint(5) unsigned NOT NULL DEFAULT 6500 COMMENT '成本比例（基点）',
  `safety_margin_bps` smallint(5) unsigned NOT NULL DEFAULT 500 COMMENT '安全余量（基点）',
  `subsidy_price` decimal(18,2) unsigned NOT NULL DEFAULT '0.10' COMMENT '补贴团价',
  `subsidy_reference_price` decimal(18,2) unsigned NOT NULL DEFAULT '0.00' COMMENT '补贴参考价',
  `subsidy_unit_loss` decimal(18,2) unsigned NOT NULL DEFAULT '0.00' COMMENT '单份补贴',
  `reserved_loss` decimal(18,2) unsigned NOT NULL DEFAULT '0.00' COMMENT '预留补贴',
  `status` varchar(20) NOT NULL DEFAULT 'gathering' COMMENT '状态',
  `expire_time` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '失效时间',
  `success_time` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '成团时间',
  `claim_expire_time` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '权益截止时间',
  `create_time` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '创建时间',
  `update_time` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_group_no` (`group_no`),
  UNIQUE KEY `uk_request_key` (`request_key`),
  KEY `idx_product_mode_status` (`product_id`,`mode`,`status`),
  KEY `idx_expire_status` (`expire_time`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='商品拼团团与风控快照';",

            "CREATE TABLE IF NOT EXISTS `{$p}addon_community_group_buy_member` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT '记录编号',
  `group_id` bigint(20) unsigned NOT NULL DEFAULT 0 COMMENT '团编号',
  `client_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '客户编号',
  `role` varchar(12) NOT NULL DEFAULT 'member' COMMENT '团内身份',
  `join_order` tinyint(3) unsigned NOT NULL DEFAULT 0 COMMENT '参团顺序',
  `status` varchar(20) NOT NULL DEFAULT 'joined' COMMENT '状态',
  `reserved_loss` decimal(18,2) unsigned NOT NULL DEFAULT '0.00' COMMENT '预留补贴',
  `order_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '订单编号',
  `final_amount` decimal(18,2) unsigned NOT NULL DEFAULT '0.00' COMMENT '成交金额',
  `expire_time` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '失效时间',
  `create_time` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '创建时间',
  `update_time` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_group_client` (`group_id`,`client_id`),
  KEY `idx_client_status` (`client_id`,`status`),
  KEY `idx_order_id` (`order_id`),
  KEY `idx_status_expire` (`status`,`expire_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='商品拼团成员与订单权益';",
        ];
    }
}
