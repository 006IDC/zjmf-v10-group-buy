# 智简魔方 V10 · 商品拼团

客户可在会员中心开团、邀请好友参团，成团后按团价下单。3 人九折，5 人八折，10 人七折。

**[下载商品拼团 1.0.0 安装包（ZIP）](https://github.com/006IDC/zjmf-v10-group-buy/releases/download/v1.0.0/community_group_buy_1.0.0_v10_import.zip)**　[详细安装说明](docs/INSTALLATION.md)　[版本说明](docs/RELEASE-1.0.0.md)

适用于 V10 10.7.5。普通拼团不需要优惠码插件。

## 第一次安装

1. 点上面的下载链接，解压 `community_group_buy_1.0.0_v10_import.zip`。如果从 GitHub 发行页下载，选同名文件，跳过 GitHub 自动生成的 Source code 压缩包。
2. 找到解压后的 `addon/community_group_buy`，只把 **`community_group_buy` 这个文件夹** 上传到V10 网站根目录下的 `public/plugins/addon/` 下。
3. 打开 V10 后台的「应用列表」，找到「商品拼团」，点击「安装」，再确认已启用。

## 开一个普通团

1. 后台打开「商品白名单与风控」，搜索并勾选允许参团的付费商品，保存。
2. 客户在会员中心选商品开团，把邀请链接发给好友。
3. 成团后，把一件对应商品加入购物车，再回「我的拼团」确认团价并下单。

**直接在购物车结算不会使用团价。普通拼团不用开启 0.1 元补贴。**

## 已经装过同名插件的站点

适用于智简魔方 V10 10.7.5 全新安装。原开源版站点请勿直接覆盖、降级或先卸载再安装，以免影响已有数据和配置。如已装过同名插件，请保留原包并先备份站点及数据库。

[兼容说明](docs/COMPATIBILITY.md) · [MIT 许可](LICENSE) · [第三方声明](THIRD_PARTY_NOTICES.md) · [安全反馈](SECURITY.md)

由[零零陆云计算](https://github.com/006IDC)独立维护。智简魔方和第三方组件按各自许可使用。

[商品白名单、拼团流程和补贴预算](docs/repository-guide.md)
