# YunChain · Digital Asset Trading Platform

> A digital-asset trading and mining-power platform rebuilt on **ThinkPHP 8**, migrated from the legacy ThinkPHP 3.1.3 codebase while keeping the existing database and business data.

**English** | [简体中文](./README.md)

---

## Overview

YunChain combines **digital-asset trading, mining power, an online mall, and team commissions** in one platform. The frontend offers a trading hall, mining-machine purchase and yield, buyback, funds, project crowdfunding, content, and a member center. The admin panel covers members, finance, mall, content, system settings, and a trading bot.

## Tech Stack

| Component | Details |
| --- | --- |
| PHP | >= 8.0 (8.2 in production) |
| ThinkPHP | 8.1 (multi-app mode) |
| think-orm / think-multi-app / think-view | 3.x / 1.x / 2.x |
| Database | MySQL 5.7+ / 8.0, table prefix `ds_` |
| Web server | Nginx / Apache, document root at `public/` |

## Features

### Frontend (`app/index`)

- **Auth**: register, login, password reset, SMS verification
- **Wallet**: deposit, withdraw, transfer, transaction history
- **Trading center**: buy / sell orders, matching, market quotes and intraday K-line
- **Mall & mining**: mining-machine purchase, mining yield, orders, membership upgrade
- **Buyback / Funds / Projects**: platform buyback, fund subscription, project support
- **Content**: news, videos, help center
- **Member center**: profile, payment QR code, password, team and referral QR code
- **Support messages**: online messages and inbox

### Admin (`app/admin`)

- Member management, finance (deposit / withdraw / buyback / retail review)
- Mall, mining machines, order management
- Content management (news, videos, notices)
- System settings (site info, bonus, withdrawal, transfer parameters)
- **Trading bot** (order maintenance and auto-matching)
- Database backup

### CLI Commands (`app/command`)

| Command | Description |
| --- | --- |
| `php think db:backup` | Back up the database to `runtime/databak/`, keeping the latest 14 files |
| `php think bot:trade` | Trading bot: purge expired orders, top up bid/ask, auto-match |

## Project Layout

```
app/
├── index/      Frontend controllers and views
├── admin/      Admin controllers and views
├── command/    CLI commands (backup, bot)
├── service/    Business services
└── model/      Data models
config/
├── database.php   Database config (not committed)
├── pco.php        Site / business config (not committed; see pco.example.php)
└── bot.php        Trading-bot config
public/           Web root (entry index.php, static assets)
extend/           Third-party extensions (e.g. phpqrcode)
route/            Route definitions
runtime/          Runtime files (cache, logs, backups)
```

## Requirements

- PHP >= 8.0 (8.2 recommended) with `pdo_mysql`, `mbstring`, `gd`, `curl`, `fileinfo`
- MySQL 5.7+ / 8.0
- Composer 2
- Nginx or Apache

## Getting Started

1. **Install dependencies**

   ```bash
   composer install
   ```

2. **Configure the database**: copy `config/database.php` and fill in your environment settings (this file is ignored by git).

3. **Configure the site**: copy the sanitized template and fill in SMS credentials:

   ```bash
   cp config/pco.example.php config/pco.php
   ```

4. **Import the database** (table prefix `ds_`).

5. **Configure the web server**: point the document root to `public/`, entry file `public/index.php`.

6. **Permissions**: make sure `runtime/` and `public/Public/` are writable.

7. **Schedule cron jobs** (`crontab -e`):

   ```cron
   # Daily database backup at 03:30
   30 3 * * * cd /path/to/project && php think db:backup >> runtime/databak.log 2>&1
   # Keep the trading bot running every 5 minutes
   */5 * * * * cd /path/to/project && php think bot:trade >> runtime/bot.log 2>&1
   ```

## Configuration

| File | Content | Committed |
| --- | --- | --- |
| `config/database.php` | Database connection (with password) | No |
| `config/pco.php` | Site name, fees, bonuses, SMS credentials (with secrets) | No (see `pco.example.php`) |
| `config/bot.php` | Trading-bot switches, order count, price range, trade frequency | Yes |

## Security Notes

- Disable debug in production: `app_debug = false`.
- Never commit `config/database.php` or `config/pco.php` to a public repository.
- Back up the database regularly and keep off-site copies.

## License

Proprietary. Redistribution or commercial use without authorization is prohibited.
