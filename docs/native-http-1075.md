# V10 10.7.5 原生 HTTP/MySQL 验收

`tests/native_http.php` 仅面向本任务隔离站：安装根固定为 `/dev/shm/006idc-public-v10-remediation-20261210/10.7.5`，HTTP 固定 `127.0.0.1:18995`，MySQL 固定 `127.0.0.1:18996/v10_public_fixture`。脚本会在检查这些地址后才操作；JWT 与数据库账号仅从环境变量读取，不回显。不会连接生产、外部支付或外部邮件。测试数据库内的团、券与订单会保留以便核对。

## 准备

1. 隔离站安装并启用商品拼团，新团无需官方 PromoCode 插件。后台 `PUT /{DIR_ADMIN}/v1/community_group_buy/settings`，JSON `{"normal_product_ids":[3],"subsidy_product_ids":[],"subsidy_enabled":0,"subsidy_budget":"0.00","subsidy_lifetime_limit":1,"group_expire_minutes":60,"claim_expire_minutes":60}`，随后用 `GET` 同前缀的 `/settings` 回读。
2. 使用 V10 原生客户登录入口取得三个不同合成客户的 JWT。不要把 JWT 写进仓库、报告或聊天。
3. 仅在本任务受控执行端设置 `ROOT`、`GROUP_TEST_DSN`（必须是 `mysql:host=127.0.0.1;port=18996;dbname=v10_public_fixture;charset=utf8mb4`）、`GROUP_TEST_DB_USER`、`GROUP_TEST_DB_PASSWORD`、可选 `GROUP_TEST_DB_PREFIX`，及 `GROUP_TEST_CLIENT_ID_1/2/3`、`GROUP_TEST_CLIENT_JWT_1/2/3`。

运行 `php tests/native_http.php --prepare`。脚本先只读核对一小时内由客户 1 发起的商品 3 普通团；恰有一个就续用它，无团才创建。若有多个候选，先只读核清并设置 `GROUP_TEST_GROUP_ID` 指向本次团。脚本按原生 `RejectRepeatRequest` 的同 IP、同 URL、同参数 3 秒限制安排参团间隔，已有成员不会再次参团。随后从 MySQL 核团已成功、三名成员各有独立权益、无官方券 ID。重复参团诊断只输出 API 状态与提示、`data` 字段名，以及前后成员/官方券的数量和业务 ID；请求返回不符合既有成员分支时先看诊断，不改运行包。JWT 和券码均不输出。遇到 HTTP 返回不明时，先查团与成员再续跑，不直接新建团。

验证本轮新发的可在原生商品页输入的券时，须用**新团和新成员**，设置 `GROUP_TEST_REQUIRE_GUI_CODE=1` 再执行 `--prepare`；脚本检查每张券恰好 9 位纯字母数字且具备大写、小写和数字。旧团仍持原长码，不能用此选项要求旧码自动变化。最终还须由本人在原生商品页实际输入并结算，不能只用 API 全长码代替页面验收。

## 新团结算

成员将一件对应商品加入购物车。打开「我的拼团」查看团价并确认下单。核对原生订单应付、订单子项合计和产品首付。取消未付款订单后，未到期权益应恢复。另测配置变化后旧报价不能提交。
