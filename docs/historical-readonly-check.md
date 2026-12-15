# 历史拼团权益只读核查

用仅有 SELECT 权限的数据库账号准备受控 INI 文件：

```ini
dsn="mysql:host=127.0.0.1;port=3306;dbname=YOUR_DB;charset=utf8mb4"
user="READ_ONLY_USER"
password="READ_ONLY_PASSWORD"
prefix="YOUR_TABLE_PREFIX"
```

在隔离或授权的数据库副本执行：`php tools/historical_readonly_check.php --config /secure/read-only.ini`。脚本只发 SELECT，并把 MySQL 会话设为只读；输出每类记录计数及最多 100 个成员或团业务 ID，不输出客户标识、权益码、账号或订单内容。

结果分别表示：已发权益的原生 `target_client_id` 不等于成员客户；权益状态与原生券状态/次数不一致；本地已使用但原生券没有对应本人订单核销记录；`gui_code_too_long` 列出权益尚未失效、但券码超过原生商品页 9 字符输入上限的成员 ID；成功补贴团的团级占用与成员占用合计不一致。`issued/prepared` 正常应未核销且无日志；`locked` 正常应已有本成员订单的一次核销，不能把正常 `used=1` 当异常。管理员主动停用券仍会列为待核，不会自动重新启用。记录可能正在由其他业务流程处理，先按业务 ID 核对原生券、订单和财务事实。脚本不会自动修改状态、占用或权益，也不输出旧券码。运行账号需读取插件团/成员表和原生 `addon_promo_code`、`addon_promo_code_log` 表。

旧长码保留原生券 ID、客户归属、使用次数和成员记录；本候选不会把长码截短或静默换券。原生优惠码管理更新入口不支持改 `code`，也无别名入口。若需让存量权益通过原生 9 字符页面使用，应先核每笔成员和官方券状态、通知持码客户，再另行授权受控迁移同一原生券的码值并回读；不得生成第二张同时有效的券冒充同一权益。
