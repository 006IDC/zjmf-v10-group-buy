<?php
// The 2.x baseline already declares the same hooks, menus and client permissions.
namespace app\common\lib { class Plugin {} }
namespace think\facade {
    class Db
    {
        public static $tables = [];

        public static function execute($sql)
        {
            if (!preg_match('/^CREATE TABLE IF NOT EXISTS `test_addon_community_group_buy_(group|member)` /', trim($sql), $match)) {
                throw new \RuntimeException('Unexpected schema write');
            }
            self::$tables[] = $match[1];
        }

        public static function name($table)
        {
            throw new \RuntimeException('Upgrade must leave V10 registrations alone: ' . $table);
        }
    }
}
namespace {
    use think\facade\Db;
    require __DIR__ . '/../CommunityGroupBuy.php';
    function config($key) { return 'test_'; }

    $addon = new \addon\community_group_buy\CommunityGroupBuy();
    foreach (['install', 'upgrade', 'upgrade'] as $step) {
        Db::$tables = [];
        if ($addon->$step() !== true || Db::$tables !== ['group', 'member']) {
            throw new RuntimeException('Unexpected group schema at ' . $step);
        }
    }
    echo "PASS installation and repeated upgrades touch only group tables\n";
}
