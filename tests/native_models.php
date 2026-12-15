<?php
// Lightweight V10 order model stand-in for standalone order lifecycle checks.
namespace app\common\model {
    class OrderModel
    {
        public static function where($field, $value)
        {
            return \think\facade\Db::name('order')->where($field, $value);
        }

        public function updateAmount($data)
        {
            $discount = (string) $data['amount'];
            $order = &\think\facade\Db::$rows['order'][0];
            $item = &\think\facade\Db::$rows['order_item'][0];
            $order['amount'] = bcadd($order['amount'], $discount, 2);
            $order['amount_unpaid'] = bcadd($order['amount_unpaid'], $discount, 2);
            $item['amount'] = bcadd($item['amount'], $discount, 2);
            return ['status' => 200];
        }
    }
}
