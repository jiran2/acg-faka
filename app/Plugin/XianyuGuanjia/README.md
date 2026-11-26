# 闲管家对接插件（XianyuGuanjia）

在 acg-faka 上实现闲管家「虚拟货源-自研系统」标准接口，让闲管家可以把本店商品当货源，
实现闲鱼下单 → 本店自动向上游采购 → 卡密回传闲管家。

## 一、已实现的接口

| 闲管家接口 | 本插件路由（完整 URL） | 说明 |
|---|---|---|
| 查询平台信息 | `POST /plugin/XianyuGuanjia/api/goofish/open/info` | 返回 app_id + features |
| 查询商户信息 | `POST /plugin/XianyuGuanjia/api/goofish/user/info` | 返回余额（分） |
| 查询商品列表 | `POST /plugin/XianyuGuanjia/api/goofish/goods/list` | 支持 keyword / 分页 |
| 查询商品详情 | `POST /plugin/XianyuGuanjia/api/goofish/goods/detail` | goods_no = 商品 code |
| 创建卡密订单 | `POST /plugin/XianyuGuanjia/api/goofish/order/purchase/create` | 幂等（管家订单号） |
| 查询订单详情 | `POST /plugin/XianyuGuanjia/api/goofish/order/detail` | 支持 order_no / out_order_no |

签到规则：`sign = md5(app_id,app_secret,md5(bodyString),timestamp,mch_id,mch_secret)`，
query 带 `mch_id/timestamp/sign`，body 原样 JSON（空 body 兼容 `{}` / 空串）。

**未实现**：直充订单、券码订单、商品调价订阅、退款申请/通知、主动回调。
（如需要，按同样结构加 Controller 即可。）

## 二、闲管家后台怎么填

进入 闲管家开放平台 → 应用 → 我的应用 → 添加应用 → **我有自研系统**：

| 字段 | 填写 |
|---|---|
| 接口网关 | `https://www.dfy2026.com/plugin/XianyuGuanjia/api` |
| AppKey（货源商户ID = mch_id） | 插件配置里的 `mch_id`（默认 `1001`） |
| AppSecret（货源商户密钥 = mch_secret） | 插件配置里的 `mch_secret` |
| IP 白名单 | 建议把闲管家 IP 段填进插件配置 `ip_allow`（可留空不限制） |

插件里的 `app_id / app_secret` 填**闲管家应用概况**里的 AppKey / AppSecret（用于验签）。

闲管家需要的版本：**ERP 专业版 / 铂金版**（高级版不能创建自研应用）；
首次绑定的闲鱼店铺有 7 天试用，无沙箱。

## 三、发货链路

```
闲鱼买家下单 → 闲管家调本插件 order/create
   → 插件在 acg-faka 建单（status=已支付）
   → 触发 Hook::USER_API_ORDER_PAY_AFTER
   → 第三方对接管理（ThirdDockManage）向上游货源（如众辉权益/卡速售）下单取卡
   → 卡密回填 order.secret，delivery_status=1
   → 插件返回 order_status=20 + card_items；若上游异步则返回 10（处理中），
     闲管家轮询 order/detail 拿结果
```

前提：
1. 「第三方对接管理」+ 对应货源组件已安装并启用，站点和克隆规则已配好；
2. **上游余额 > 0**，否则下单失败（order_status=30）；
3. 插件配置 `test_mode` 正式使用时改 **0**（默认 1：不下真单，返回 TEST- 开头的假卡密）。

## 四、上线前检查清单

- [ ] 插件配置 `test_mode = 0`
- [ ] `app_id/app_secret` 已换成你自己的闲管家应用（不是示例值）
- [ ] `mch_id/mch_secret` 已改成一串随机值，并同步填到闲管家「货源授权信息」
- [ ] `https://www.dfy2026.com` 公网可访问、证书有效（闲管家强制 HTTPS 回调网关）
- [ ] 闲管家 IP 段填入 `ip_allow`（可选）
- [ ] 上游货源余额充足
- [ ] 用闲管家「下单测试」跑一笔真实小额订单

## 五、运维

- 请求日志：`app/Plugin/XianyuGuanjia/runtime.log`（每行：时间、路由、IP、耗时、code、body、响应）
- 插件目录独立，acg-faka 一键升级不会覆盖；升级后确认 `Config/Config.php` 里 `STATUS` 仍为 1
- 订单落库使用 `order.request_no = 闲管家订单号` 做幂等，重复请求不会重复下单
- 本插件不注册任何 Hook，纯路由实现 → 不受“本地插件 Hook 不注册”问题影响

## 六、部署流程（服务器不碰 git，仓库只当代码备份）

开发在本地仓库 `D:\ds\kss\acg-faka`（分支 `feature/xianyu-guanjia`），推送后从本地部署到服务器：

````bash
# 1) 本地：改完代码，提交并推送（GitHub 走 443，本地 ~/.ssh/config 已配）
cd D:\ds\kss\acg-faka
git add app/Plugin/XianyuGuanjia
git commit -m "feat: xxx"
git push

# 2) 部署到服务器（备份旧版本 → 覆盖 → 语法检查 → reload php-fpm）
python D:\ds\kss\tools\deploy_plugin.py --src patch/xgj --dst /var/www/acg-faka/app/Plugin/XianyuGuanjia --enable
````

部署脚本要点：
- 默认**不覆盖** `Config/Config.php`（保留服务器上的密钥/开关配置），需要覆盖时加 `--with-config`；
- 每次部署自动备份为 `<dst>.bak-时间戳`，只保留最近 3 份；
- 部署后自动 `php -l` 语法检查并 reload `php8.5-fpm`；
- `--enable` 会把 `STATUS` 置 1。