# 智简魔方 V10 插件离线升级工具

如果你只想安装一个插件，直接去[下面的插件列表](#插件下载)找它就行。第一次安装用不到这个工具。

如果你希望以后换好插件文件，V10 后台就自动更新版本号，可以给网站加一个计划任务。每个站点只设置一次。新版安装包仍要自己下载和上传，服务器不用访问 GitHub。

**[下载离线升级工具 1.1.2（ZIP）](https://github.com/006IDC/v10-offline-upgrade-public/releases/download/v1.1.2/v10-offline-upgrade-1.1.2.zip)**　[下载校验文件](https://github.com/006IDC/v10-offline-upgrade-public/releases/download/v1.1.2/SHA256SUMS.txt)

适用于智简魔方 V10 10.7.5 单站点。工具只处理下表中已安装的插件。停用的插件升级后仍然停用。

## 插件下载

点插件名进入对应首页，再点顶部带「安装包（ZIP）」的链接。只下载要用的那一款即可。

| 插件 | 用途 |
| --- | --- |
| [销售中心](https://github.com/006IDC/v10-distribution-public) | 给销售员工分配客户、设置商品提成 |
| [代金券](https://github.com/006IDC/v10-voucher-public) | 给指定客户发固定金额的代金券，可限制使用时间和商品 |
| [用户关怀](https://github.com/006IDC/v10-client-care-public) | 按注册时间、活跃度或购买的商品筛选客户，定时发送站内信和邮件 |
| [商品拼团](https://github.com/006IDC/v10-group-buy-public) | 客户可在会员中心开团、邀请好友参团，成团后按团价下单 |
| [易支付 V1 网关](https://github.com/006IDC/v10-easypay-gateway-public) | 让客户在 V10 账单页选择易支付付款 |
| [极验 GT4 验证码](https://github.com/006IDC/v10-geetest-gt4-public) | 在 V10 的登录、注册等页面使用极验第四代人机验证 |
| [推介计划](https://github.com/006IDC/v10-referral-public) | 客户分享邀请链接，好友注册并购买指定商品后，推荐人可获得佣金 |
| [用户等级](https://github.com/006IDC/v10-customer-grade-public) | 给客户指定等级，让他们新购某些商品时享受折扣 |

## 第一次设置

### 1. 把升级工具放到服务器上

先备份网站文件和数据库。解压 `v10-offline-upgrade-1.1.2.zip`，把整个 `v10-upgrade` 文件夹上传到网站公开目录以外，例如 `/opt/v10-upgrade/`。这个工具不用在 V10 后台安装。

上传后，检查文件夹里有没有 `upgrade.php`、`catalog.json`、`README.md` 和 `state` 目录。运行网站的账号需要能读这些文件，能写入 `state`。

### 2. 在服务器面板添加计划任务

选择「Shell 脚本」，执行周期选每分钟一次，执行用户选运行网站的普通账号。先把下面三处示例路径换成自己服务器上的路径。

| 示例 | 应该填什么 |
| --- | --- |
| `/www/server/php/74/bin/php` | 这个网站使用的 PHP 命令路径 |
| `/opt/v10-upgrade/upgrade.php` | 刚上传的升级脚本位置 |
| `/www/wwwroot/example` | V10 网站根目录，里面能看到 `config.php`、`vendor` 和 `public` |

```sh
/www/server/php/74/bin/php -d opcache.enable_cli=0 -d display_errors=0 /opt/v10-upgrade/upgrade.php --run /www/wwwroot/example
```

每个网站保存一条任务即可。没有待升级的插件时，日志留空是正常的。

<details>
<summary>面板只能选 root，或使用 crontab 怎么办？</summary>

如果面板只允许 root 运行，请管理员在命令前加 `/usr/sbin/runuser -u www -- `，将 `www` 换成站点的实际账号。如果使用站点账号的 crontab，请在命令前加 `* * * * *`。

命令行 PHP 需要和网站使用相同的版本、扩展和配置，支持 `flock`。PHP-FPM 需要正常检查文件修改时间。站点账号应能写入 V10 的 `runtime`、插件分类目录、插件版本标记和工具的 `state` 目录。任务目录建议归站点账号所有，权限设为 0700。不要使用 777。

</details>

## 以后怎么升级插件？

1. 备份数据库和原插件目录。在能访问 GitHub 的电脑上下载新版插件 ZIP，核对校验文件。不要下载 Source code。
2. 在电脑上解压，按原位置上传整个插件文件夹，连同里面的 `v10-manifest.json` 一起覆盖。例如销售中心只换 `public/plugins/addon/six_distribution/`，别替换整个 `addon` 目录。
3. 等下一次任务执行。日志出现 `UPDATED` 后，到 V10 后台的「应用列表」「支付接口管理」或「验证码接口管理」查看新版本号。无需手动清缓存。

建议在访问量少时更换文件。上传未完成时，网站可能已经开始读取新文件。若新版删除过文件，请先在网站目录外准备好完整的新目录，再替换对应插件目录，以免新旧文件混在一起。

### 只想运行一次？

不用添加计划任务。用站点账号在终端执行下面的检查命令，同样要改成实际路径。

```sh
/www/server/php/74/bin/php -d opcache.enable_cli=0 /opt/v10-upgrade/upgrade.php --check /www/wwwroot/example
```

看到要升级的插件显示 `READY`，确认没有报错后，把命令中的 `--check` 换成 `--run` 再执行一次。它会处理本站所有符合条件的待升级插件。

### 升级工具本身怎么更新？

已用 1.1.2 就不用再装。更新旧工具时，先暂停计划任务并等当前任务结束。把新包里的 `upgrade.php`、`catalog.json` 和 `README.md` 一起覆盖到原任务目录，保留 `state`、权限、站点路径和定时设置，再恢复运行。旧版 1.0.0 不认识新版插件里的校验清单。

## 版本号没有变化？

| 日志里的提示 | 该怎么做 |
| --- | --- |
| `busy` | 上一次还在运行，稍后再看。 |
| `root`、`permissions`、`preflight permissions` | 检查执行账号和上面列出的目录权限。 |
| `incomplete`、`unexpected-file`、`manifest` | 核对是否漏传文件、混入旧文件或清单不匹配。重新上传干净完整的插件目录，下一次任务会再检查。 |
| `preflight config` | 极验配置无法读取。先备份，在后台修正配置或从有效备份恢复。 |
| `range` | 当前版本或目标版本超出了下表的支持范围。 |
| `review`、`rejected`、`postcondition` | 暂停任务，保留日志和 `state`，核对 V10 日志、插件数据和版本。必要时一并恢复更新前的数据库、站点文件和任务状态。不要删状态记录或手改数据库版本号强行重跑。 |

## 哪些版本可以升级？

支持同一系列内的补丁升级，例如销售中心 3.0.10 升到 3.0.11。工具不负责降级、跨系列升级或从其他产品迁移数据。

| 插件与正式下载 | 最早支持 | 旧包兼容版本 | 首个内置清单版本 |
|---|---|---|---|
| [用户关怀](https://github.com/006IDC/v10-client-care-public/releases/latest) | 0.5.2 | 0.5.3 | 0.5.4 |
| [独立用户等级](https://github.com/006IDC/v10-customer-grade-public/releases/latest) | 1.1.9 | 1.1.10 | 1.1.11 |
| [销售中心](https://github.com/006IDC/v10-distribution-public/releases/latest) | 3.0.8 | 3.0.9 | 3.0.10 |
| [易支付](https://github.com/006IDC/v10-easypay-gateway-public/releases/latest) | 1.0.7 | 1.0.8 | 1.0.9 |
| [极验 GT4](https://github.com/006IDC/v10-geetest-gt4-public/releases/latest) | 1.3.11 | 1.3.12 | 1.3.13 |
| [商品拼团](https://github.com/006IDC/v10-group-buy-public/releases/latest) | 2.0.3 | 2.0.4 | 2.0.5 |
| [推介计划](https://github.com/006IDC/v10-referral-public/releases/latest) | 4.0.8 | 4.0.9 | 4.0.10 |
| [代金券](https://github.com/006IDC/v10-voucher-public/releases/latest) | 3.1.1 | 3.1.2 | 3.1.3 |

表中的「旧包兼容版本」可以使用不带清单的原始 ZIP，校验数据已随工具提供。后续新包需要自带清单。工具只在本地核对文件，能发现漏传、混装和损坏，不能证明下载来源。请从可信的发行页下载，并在上传前对照 SHA-256 校验文件。

停止计划任务只会停止自动升级。插件仍可独立安装、启停和卸载。离线指升级时不需要外网，V10 仍要能访问自己的数据库。支付、验证码等功能按各自的要求联网。验证环境为 PHP 7.4.34、MySQL 5.7.44，未验证多台服务器共用一个站点或外部 CDN 缓存的情况。
