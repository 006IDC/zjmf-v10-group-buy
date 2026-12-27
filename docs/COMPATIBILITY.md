> 内部验收 1.0.1 使用随附的 `six_group_buy_1.0.1_v10_import.zip`，仅在 10.7.5 默认模板隔离站试用。下方下载链接指向已发布旧版。

# 商品拼团兼容说明

适用于智简魔方 V10 10.7.5 全新安装。原开源版站点请勿直接覆盖、降级或先卸载再安装，以免影响已有数据和配置。如已装过同名插件，请保留原包并先备份站点及数据库。

适用于 V10 10.7.5。普通拼团不需要优惠码插件。

安装目录为 `public/plugins/addon/six_group_buy/`。无需安装离线升级工具。请先在测试站验证本机 PHP 扩展、模板和第三方服务配置。

## 与旧标识共存

新装身份为 `SixGroupBuy / six_group_buy`，使用 `addon_six_group_buy_group`、`addon_six_group_buy_member` 独立表及 `/v1/six_group_buy` 接口。不会读取或迁移 `CommunityGroupBuy / community_group_buy` 的配置、团和成员。两者同时启用时可能各自展示拼团入口及处理同一商品，运营上应只启用一个；已有旧版数据须保留原插件处理，不得覆盖旧目录或按升级包使用本候选。
