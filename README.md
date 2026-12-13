# 云链 YunChain · 数字资产交易平台

> 基于 **ThinkPHP 8** 重构的数字资产交易 / 矿机算力平台，由旧版 ThinkPHP 3.1.3 迁移而来，沿用原有数据库与业务数据。

[English](./README.en.md) | **简体中文**

---

## 简介

云链是一个集**数字资产交易、矿机算力、商城、团队返佣**于一体的平台。前台提供交易大厅、矿机购买与挖矿收益、回购、基金、项目众筹、内容资讯与会员中心；后台提供会员、财务、商城、内容、系统配置与交易机器人等管理能力。

## 技术栈

| 组件 | 说明 |
| --- | --- |
| PHP | >= 8.0（生产使用 8.2） |
| ThinkPHP | 8.1（多应用模式） |
| think-orm / think-multi-app / think-view | 3.x / 1.x / 2.x |
| 数据库 | MySQL 5.7+ / 8.0，表前缀 `ds_` |
| Web 服务器 | Nginx / Apache，站点根目录指向 `public/` |

## 功能模块

### 前台（`app/index`）

- **认证**：注册、登录、找回密码、短信验证码
- **钱包**：充值、提现、转账、资金明细
- **交易中心**：买入 / 卖出挂单、撮合成交、行情与分时 K 线
- **商城与矿机**：矿机购买、挖矿收益、订单管理、加盟升级
- **回购 / 基金 / 项目**：平台回购、基金申赎、项目支持
- **内容**：新闻、视频、帮助中心
- **会员中心**：个人资料、收款码、登录密码、团队与推广二维码
- **客服消息**：在线留言与消息列表

### 后台（`app/admin`）

- 会员管理、财务（充值 / 提现 / 回购 / 零售审核）
- 商城、矿机、订单管理
- 内容管理（新闻、视频、公告）
- 系统设置（站点信息、奖金、提现、转账等参数）
- **交易机器人**（挂单维持与自动成交）
- 数据库备份

### 命令行（`app/command`）

| 命令 | 作用 |
| --- | --- |
| `php think db:backup` | 数据库备份到 `runtime/databak/`，保留最近 14 份 |
| `php think bot:trade` | 交易机器人：清理过期挂单、补足买卖单、自动成交 |

## 目录结构

```
app/
├── index/      前台控制器与视图
├── admin/      后台控制器与视图
├── command/    命令行命令（备份、机器人）
├── service/    业务服务层
└── model/      数据模型
config/
├── database.php   数据库配置（不入库）
├── pco.php        站点 / 业务配置（不入库，参考 pco.example.php）
└── bot.php        交易机器人配置
public/           Web 根目录（入口 index.php、静态资源）
extend/           扩展库（如 phpqrcode）
route/            路由定义
runtime/          运行时目录（缓存、日志、备份）
```

## 环境要求

- PHP >= 8.0（推荐 8.2），需扩展：`pdo_mysql`、`mbstring`、`gd`、`curl`、`fileinfo`
- MySQL 5.7+ / 8.0
- Composer 2
- Nginx 或 Apache

## 快速开始

1. **安装依赖**

   ```bash
   composer install
   ```

2. **配置数据库**：复制 `config/database.php` 并按环境填写（该文件已在 `.gitignore` 中，不会入库）。

3. **配置站点**：复制脱敏模板并填写短信接口等信息：

   ```bash
   cp config/pco.example.php config/pco.php
   ```

4. **导入数据库**（表前缀 `ds_`）。

5. **配置 Web 服务器**：站点根目录指向 `public/`，入口文件 `public/index.php`。

6. **目录权限**：确保 `runtime/`、`public/Public/` 可写。

7. **配置定时任务**（`crontab -e`）：

   ```cron
   # 每日 03:30 数据库备份
   30 3 * * * cd /path/to/project && php think db:backup >> runtime/databak.log 2>&1
   # 每 5 分钟维持交易机器人
   */5 * * * * cd /path/to/project && php think bot:trade >> runtime/bot.log 2>&1
   ```

## 配置说明

| 文件 | 内容 | 是否入库 |
| --- | --- | --- |
| `config/database.php` | 数据库连接（含密码） | 否 |
| `config/pco.php` | 站点名称、税费、奖金、短信接口等（含密钥） | 否（参考 `pco.example.php`） |
| `config/bot.php` | 交易机器人开关、挂单数量、价格区间、成交频率 | 是 |

## 安全建议

- 生产环境关闭调试：`app_debug = false`。
- 切勿将 `config/database.php`、`config/pco.php` 提交至公开仓库。
- 定期执行数据库备份并异地留存。

## 许可

私有项目，未经授权禁止分发或用于商业用途。
