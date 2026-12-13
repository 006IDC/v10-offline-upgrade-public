# V10 独立覆盖升级任务 1.1.1（离线版）

[下载任务 ZIP](https://github.com/006IDC/v10-offline-upgrade-public/releases/download/v1.1.1/v10-offline-upgrade-1.1.1.zip) · [核对 SHA-256](https://github.com/006IDC/v10-offline-upgrade-public/releases/download/v1.1.1/SHA256SUMS.txt)

适用智简魔方 V10 10.7.5 单站点。每站设置一次。此包放在网站之外，不能导入到 V10 插件管理。各款插件仍按原方式独立安装、启停和卸载。只安装其中一款也可以使用。卸掉定时任务只会停止自动升级。

**已经装过任务 1.0.0 或 1.1.0 的站点** 请在没有任务正在执行时，将本包中的 upgrade.php、catalog.json 和 README.md 覆盖到原任务目录，保留原 state 目录、站点路径、权限和定时设置。只需更新这一次任务文件。1.0.0 不能识别新包里的额外清单文件。

## 首次设置

1. 备份站点文件和数据库。将任务包解压到站点公开目录之外，例如 `/opt/v10-upgrade`。让运行 V10 的非 root 站点用户可读脚本和清单，并可写其中的 `state` 目录。目录权限建议 0700，属主为该站点用户。站点用户须可写 V10 的 runtime、相应插件分类目录和版本标记。不要开放全局写权限。
2. 在服务器的计划任务中选择 Shell 脚本，以该站点用户每分钟运行一次。下方命令里的 PHP、任务目录和站点根目录按实际位置替换。站点根目录下应能看到 config.php、vendor 和 public。使用与该站点 PHP-FPM 相同版本、扩展和配置的 PHP CLI，PHP-FPM 须正常检查文件时间戳。原版运行环境为 PHP 7.4.34、MySQL 5.7.44。确认站点 CLI 能使用 flock 并写入运行目录。升级任务无需访问外网，V10 仍需能连接自己的数据库。
3. 复制下列命令并保存。使用用户 crontab 时在命令前加 `* * * * *`。每站保留一份任务和一个调度。不要把命令放到网页入口。

```sh
/www/server/php/74/bin/php -d opcache.enable_cli=0 -d display_errors=0 /opt/v10-upgrade/upgrade.php --run /www/wwwroot/example
```

面板以 root 运行且无法选站点用户时，可由管理员在命令前加 `/usr/sbin/runuser -u www -- `，把 www 替换为真实站点用户。查看面板计划任务日志。空闲时退出码为 0，没有输出。可选的 `--check` 检查待升级项的文件和必要写入权限，通过时输出 READY，不调用升级方法。

## 以后怎样更新

1. 在任意联网设备上获取可信的插件安装 ZIP，按独立提供的摘要核对完整性，再上传到 VPS。后续新版本请确认插件目录里有 v10-manifest.json，随其余文件一起覆盖。先备份，建议在维护窗口操作。解压后按包内原有的 addon、gateway 或 captcha 层级覆盖到 `站点根目录/public/plugins/`，保留插件目录名。仅上传一个未解压 ZIP 不会触发更新。不要混入源码包、隐藏文件或本地改动。若新版删过文件，应在站外解压完整目录后整体替换该插件目录，避免遗留文件。任务不会自动删除站点文件。
2. 等下次调度。任务只升级已安装的白名单组件，校验文件清单和 SHA-256 后调用 V10 自带的 PluginModel::localUpgrade。版本登记、插件升级方法和插件缓存更新由 V10 处理。任务不会启用已停用的插件，不要求用户调用接口、手动清缓存或重启服务。已打开的页面按正常方式重新进入即可。覆盖过程不具备原子性，上传未完成时 V10 仍可能读取文件。
3. 日志出现 UPDATED 和新旧版本后，在后台插件、支付接口或验证码列表确认新版本。任务同时核对数据库版本、安装 ID、启停、版本标记与文件。保留 state 目录，它记录已处理的版本和未完成升级，不含站点密码。

**不设置定时任务**　先备份，按上方说明放好独立任务并完整覆盖插件目录。用站点用户在终端或面板执行以下两条命令，替换 PHP、任务和站点路径。预检报错时先停止并排查。执行会处理该站全部符合条件的待升级插件。

```sh
/www/server/php/74/bin/php -d opcache.enable_cli=0 /opt/v10-upgrade/upgrade.php --check /www/wwwroot/example
/www/server/php/74/bin/php -d opcache.enable_cli=0 /opt/v10-upgrade/upgrade.php --run /www/wwwroot/example
```

确认日志出现目标插件的 `UPDATED`，并核对后台版本。已是目标版本时重复运行不会再次升级。

## 支持范围

| 插件与正式下载 | 最早支持 | 旧包兼容版本 | 首个内置清单版本 |
|---|---|---|---|
| [用户关怀](https://github.com/006IDC/v10-client-care-public/releases/latest) | 0.5.2 | 0.5.3 | 0.5.4 |
| [用户等级与推广权益](https://github.com/006IDC/v10-client-level-public/releases/latest) | 2.0.6 | 2.0.7 | 2.0.8 |
| [独立用户等级](https://github.com/006IDC/v10-customer-grade-public/releases/latest) | 1.1.9 | 1.1.10 | 1.1.11 |
| [销售中心](https://github.com/006IDC/v10-distribution-public/releases/latest) | 3.0.8 | 3.0.9 | 3.0.10 |
| [易支付](https://github.com/006IDC/v10-easypay-gateway-public/releases/latest) | 1.0.7 | 1.0.8 | 1.0.9 |
| [极验 GT4](https://github.com/006IDC/v10-geetest-gt4-public/releases/latest) | 1.3.11 | 1.3.12 | 1.3.13 |
| [商品拼团](https://github.com/006IDC/v10-group-buy-public/releases/latest) | 2.0.3 | 2.0.4 | 2.0.5 |
| [推介计划](https://github.com/006IDC/v10-referral-public/releases/latest) | 4.0.8 | 4.0.9 | 4.0.10 |
| [代金券](https://github.com/006IDC/v10-voucher-public/releases/latest) | 3.1.1 | 3.1.2 | 3.1.3 |

本版本在本地读取每个插件自带的 v10-manifest.json。清单包含插件版本和按 public/plugins 相对路径记录的运行文件 SHA-256，清单本身不参与自校验。校验用于检出漏传、混装和损坏，不提供发行者身份证明。请在部署前核对可信渠道提供的整包摘要，因为 V10 可能在任务执行前就加载插件。

表中“旧包兼容版本”也可使用原先没有内置清单的正式 ZIP，任务自带这些版本的校验数据。后续只接受从表中最早支持版本或以上向同主次版本的正式补丁升级，要求新包包含匹配的离线清单。主次版本变更或降级需另行验收。测试环境已禁止升级进程建立 IPv4 和 IPv6 套接字。范围仅覆盖安装后的升级流程，不改变支付、验证码等业务自身的网络需要。其他 V10 版本、集群、多节点和外部 CDN 缓存未测。

## 日志和恢复

- `incomplete`、`unexpected-file` 或 `manifest` 表示文件缺失、摘要不符、目录有多余文件或清单不匹配。核对安装包并完整替换该插件目录。清单缺失、过期时不会联网补取，文件补齐后下一轮会自动重试。不要删除业务数据。
- `preflight permissions` 表示执行用户不能正常写入。检查站点 runtime、插件分类目录、已有的插件版本标记文件和任务的 state 目录，修复属主和必要权限后再试。不要使用 777。预检不能排除运行中权限改变或磁盘写满。
- `preflight config` 表示极验现有配置无法解析。先备份，再在后台修正或从有效备份恢复。上述预检失败均未开始该插件的迁移，下一轮可自动重试。
- `range` 表示版本超出支持范围。`busy` 表示上一任务仍在运行。`root` 或 `permissions` 请核对运行身份及目录权限。
- `review`、`rejected` 或 `postcondition` 表示升级中断、被 V10 拒绝或结果未通过复核。旧任务遗留的待核记录同样需要核查。暂停该站任务，保留日志和 state。先核对 V10 日志、该插件数据与版本，必要时一并恢复更新前的数据库、站点文件和任务状态。切勿仅改数据库版本或删除状态强行重跑。
