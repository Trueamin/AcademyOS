![AcademyOS — Full-Stack Programming Academy Infrastructure crafted by Trueamin](docs/images/banner.png)

# AcademyOS — Public Edition

[توضیحات فارسی](#persian)

**AcademyOS** (crafted by **Trueamin**) is a sanitized, self-hostable public edition of a full-stack programming academy platform built with **PHP 8.2+**, **MySQL / MariaDB**, and the **Telegram Bot API** — with zero framework bloat. It brings together a **14-module bilingual Telegram bot**, a **terminal-themed admin panel** with **TOTP 2FA** and an embedded shell, an interactive **Career Mini App**, optional **AI tutor** and **code runner** adapters, a **read-only REST API v1**, **Zarinpal** payment/wallet billing, and checksummed backups.

> **Public Edition Sanitization:** Live credentials, `config/config.php`, personal domains, and deployment-specific files have been stripped. Use `config/config.sample.php` to configure your own instance.

## Gallery

Preview illustrations rendered with bundled **Vazir 16.1.0** reflecting the real architecture, themes, and verified static metrics of **AcademyOS v1.3.4**. Select any image to view at full size.

| Matrix · Terminal Admin Panel | Dracula · Career Mini App (Persian RTL) |
| --- | --- |
| [![AcademyOS Matrix admin dashboard](docs/images/admin-matrix.png)](docs/images/admin-matrix.png) | [![AcademyOS Dracula Career Mini App](docs/images/career-dracula.png)](docs/images/career-dracula.png) |
| **Cyan · System Architecture & Flow** | **Amber · Security Posture & Checklist** |
| [![AcademyOS system architecture diagram](docs/images/architecture-cyan.png)](docs/images/architecture-cyan.png) | [![AcademyOS security audit and release checklist](docs/images/security-amber.png)](docs/images/security-amber.png) |

## Key Features

- **14 Modular Telegram Bot Handlers (`src/Bot/Modules/`)** — Onboarding, adaptive placement quiz, learning paths, interactive lessons, exercises, spaced-repetition reviews, timed challenges, mini-games, guided multi-step projects with instructor review, AI tutor, profile/XP/streaks/achievements, commerce/wallet shop, and self-service API token issuance (`en` / `fa`).
- **Terminal-Themed Admin Panel (`public/admin/`)** — Linux terminal aesthetic with **4 dark themes** (`Matrix`, `Amber`, `Cyan`, `Dracula`), RBAC roles (`owner`, `admin`, `editor`, `support`), resource CRUD, live reports, CSV exports (with formula-injection protection + UTF-8 BOM), broadcast queue, backups, and an interactive `academy-shell` drawer (`Ctrl + \``).
- **Telegram Career Mini App (`public/career/`)** — RTL web app secured via Telegram `WebAppData` HMAC-SHA256 verification, tracking 5 career milestones, weekly XP bars, review suggestions, a 5-scenario technical interview simulator, and a built-in mini-shell.
- **Pluggable AI & Code Execution Services** — Supports **OpenAI-compatible** and **Anthropic** AI providers plus **Judge0** and **Piston** code runners, all routed through SSRF-hardened `App\Core\ServiceUrl`.
- **48-Table MySQL Schema & Seeders** — Normalized InnoDB `utf8mb4` schema covering curriculum, progress, AI memory, gamification, projects, commerce, audit logs, and backups, paired with idempotent seed scripts.
- **Personal Read-Only REST API v1 (`public/api/v1/`)** — Bearer tokens (`aca_...`) stored solely as SHA-256 hashes (max 5 active per user, 30-day TTL) serving `me` and `progress` endpoints with per-token and per-IP rate limiting.
- **Self-Hosting Ready** — Includes both an HTTPS config-only browser installer (`public/installer/`) and a CLI installer (`php cli/academy.php setup`), plus `.htaccess` rules for cPanel/shared hosting and GitHub Actions CI (`php -l` on PHP 8.2 & 8.3).

## Quick Start

### Requirements

- **PHP 8.2+** with extensions: `pdo_mysql`, `curl`, `mbstring`, `json`, `openssl`, `session`, `zip`, `ctype`
- **MySQL / MariaDB** (`InnoDB`, `utf8mb4`)
- **HTTPS** domain reachable by `api.telegram.org`
- **Telegram Bot Token** from `@BotFather`

### Installation (Browser Installer or SSH)

1. Upload or clone this repository. **Best practice:** point your web server's document root directly to `public/`. On Apache/cPanel shared hosts where the document root is `public_html/`, the root `.htaccess` blocks direct HTTP access to private directories (`src`, `config`, `storage`, `database`, `cron`, `cli`, `docs`).
2. Create an empty MySQL/MariaDB database and user with full privileges on that database.
3. Copy the sample configuration file:
   ```bash
   cp config/config.sample.php config/config.php
   ```
4. Edit `config/config.php` and fill in `db.name`, `db.user`, `db.pass`, `base_url` (e.g., `https://academy.example.com`), `setup.owner_password` (12–72 bytes), `setup.bot_token`, and a random 24–128 ASCII `setup.web_setup_key` (generate via `php -r "echo bin2hex(random_bytes(24));"`). Leave `app_key` blank so it is auto-generated.
5. Run the installer:
   - **Browser (HTTPS only):** visit `https://academy.example.com/installer/` and submit `web_setup_key`.
   - **SSH CLI:** run `php cli/academy.php setup` from the project root.
6. Add a **Cron Job** running every 5 minutes:
   ```cron
   */5 * * * * /usr/local/bin/php /path/to/AcademyOS/cron/cron.php >> /path/to/AcademyOS/storage/logs/cron.log 2>&1
   ```
7. Sign in at `https://academy.example.com/admin/` and configure optional AI providers, code runners, or payment keys inside the panel. **Back up `config/config.php` (with the generated `app_key`) privately and remove `public/installer/` and `public/install/` afterward.**

> Detailed Persian installation instructions are available in [`docs/INSTALL-FA.txt`](docs/INSTALL-FA.txt).

## CLI Commands

```bash
php cli/academy.php setup                 # Full setup from config/config.php
php cli/academy.php migrate               # Apply schema upgrades
php cli/academy.php seed                  # Re-run idempotent curriculum seeder
php cli/academy.php admin:create <u> <p>  # Create or reset an owner account
php cli/academy.php webhook:set           # Register Telegram webhook + commands
php cli/academy.php webhook:info          # Inspect Telegram webhook status
php cli/academy.php webhook:delete        # Remove webhook
php cli/academy.php cron                  # Execute scheduled tasks immediately
```

## Security Overview

See [`SECURITY.md`](SECURITY.md) for the full security model and reporting guide. Highlights:

- **PDO prepared statements** throughout (`App\Core\DB`, 504 calls, `ATTR_EMULATE_PREPARES => false`).
- **AES-256-GCM encryption** for stored bot tokens, AI keys, payment merchant IDs, and TOTP secrets.
- **TOTP 2FA** with replay protection (`totp_last_step`), 5-strike account lockout, CSRF validation, and SHA-256 hashed session/API tokens.
- **SSRF defense** (`App\Core\ServiceUrl`) enforcing HTTPS, blocking private/reserved IP ranges, disabling redirects/proxies, and pinning DNS via `CURLOPT_RESOLVE`.
- **Telegram webhook & Mini App verification** using `hash_equals` on `X-Telegram-Bot-Api-Secret-Token` and HMAC-SHA256 `WebAppData` with `auth_date` expiry.
- **Static verification note:** `php -l` CI is configured via `.github/workflows/php-lint.yml` across PHP 8.2 and 8.3. Before live payment launch, verify Zarinpal currency settings (Toman vs. Rial) in a sandbox merchant account.

## Repository Structure

```text
AcademyOS/
├── .github/workflows/php-lint.yml  # Automated PHP 8.2 & 8.3 syntax checks
├── cli/academy.php                 # CLI management & setup utility
├── config/
│   ├── config.sample.php           # Clean configuration template (copy to config.php)
│   ├── modules.php                 # 14 registered Telegram bot modules
│   └── admin_*.php / cron_tasks.php
├── cron/cron.php                   # 5-minute scheduled job runner
├── database/
│   ├── schema.sql                  # 48-table MySQL/MariaDB InnoDB schema
│   └── seed/                       # Idempotent curriculum, projects, games & paths
├── docs/
│   ├── ARCHITECTURE.md             # System & module architecture map
│   ├── API.md                      # Personal REST API v1 & bot callback contracts
│   ├── INSTALL-FA.txt              # Persian deployment guide (sanitized)
│   └── images/                     # README banner & gallery visuals
├── public/
│   ├── admin/                      # Terminal-themed admin panel entrypoint
│   ├── api/v1/                     # Bearer-authenticated read-only REST API
│   ├── assets/                     # CSS, vanilla JS & bundled Vazir fonts (+ LICENSE.txt)
│   ├── career/                     # Telegram Career Mini App (HMAC-verified)
│   ├── install/ & installer/       # HTTPS config-only browser installer
│   ├── pay/callback.php            # Server-verified Zarinpal payment callback
│   └── webhook.php                 # Secret-verified Telegram webhook receiver
├── src/
│   ├── Admin/                      # Auth (TOTP), CRUD, terminal shell & views
│   ├── Bot/                        # Kernel, Telegram API client, i18n & 14 modules
│   ├── Core/                       # Config, DB, Log, Security, ServiceUrl, Settings, Totp
│   ├── Install/                    # ConfigInstaller, CronInstaller, Installer, Migrator
│   ├── Seed/                       # Seeder orchestrator
│   └── Services/                   # AI, Runners, Payment, Shop, Backup, Mastery, Gamify
├── storage/                        # Logs, cache & checksummed backups (gitignored)
├── LICENSE                         # MIT License
└── SECURITY.md                     # Security policy & hardening notes
```

## Fonts & Credits

- Persian typography uses **Vazir 16.1.0** by Saber Rastikerdar, bundled locally under its original license (`public/assets/fonts/LICENSE.txt`).
- Zarinpal v4 API reference documented in `docs/API.md`.

## License & Author

Released under the [MIT License](LICENSE).

Crafted by **Trueamin** — [github.com/Trueamin](https://github.com/Trueamin)

---

<a id="persian"></a>
<div dir="rtl">

## AcademyOS — نسخه‌ی عمومی (ساخته شده توسط Trueamin)

**AcademyOS** نسخه‌ی عمومی و پاک‌سازی‌شده‌ی یک پلتفرم کامل آموزش برنامه‌نویسی است که با **PHP 8.2+**، **MySQL / MariaDB** و **Telegram Bot API** (بدون هیچ فریم‌ورک سنگین) ساخته شده است. این نسخه شامل ربات تلگرام ۱۴ ماژوله (فارسی/انگلیسی)، پنل مدیریت ترمینالی با **TOTP 2FA** و شِل داخلی، مینی‌اپ **مسیر شغلی (`/career`)**، اتصال اختیاری به سرویس‌های هوش مصنوعی و اجراکننده‌های کد، **REST API نسخه ۱**، سیستم پرداخت/کیف پول و بکاپ‌گیری با بررسی checksum است.

> **پاک‌سازی برای انتشار عمومی:** فایل `config/config.php`، دامنه‌ی واقعی استقرار و تمام اطلاعات حساس از این بسته حذف شده‌اند. برای نصب روی سرور خودتان از قالب تمیز `config/config.sample.php` استفاده کنید.

### امکانات کلیدی

- **ربات تلگرام ۱۴ ماژوله:** ثبت‌نام و تعیین سطح، مسیرهای آموزشی، درس تعاملی، تمرین عملی، مرور زمان‌بندی‌شده، چالش زمان‌دار، مینی‌گیم، پروژه‌های چندمرحله‌ای با بازبینی مدرس، مربی هوش مصنوعی، پروفایل/XP/نشان‌ها، فروشگاه/کیف پول و صدور توکن API شخصی.
- **پنل مدیریت ترمینالی با ۴ تم تیره:** `Matrix`، `Amber`، `Cyan` و `Dracula` همراه با سطوح دسترسی (RBAC)، فرم‌های CRUD، گزارش‌ها، خروجی CSV امن، صف پیام همگانی و ترمینال داخلی (`Ctrl + \``).
- **مینی‌اپ مسیر شغلی (`public/career/`):** احراز هویت با امضای `HMAC-SHA256` تلگرام (`WebAppData`)، ۵ مرحله‌ی مسیر شغلی، نمودار XP هفتگی، شبیه‌ساز مصاحبه‌ی فنی و شِل داخلی.
- **امنیت سطح تولید:** کوئری‌های پارامتری PDO (`504` فراخوانی)، رمزنگاری `AES-256-GCM`، قفل حساب بعد از ۵ خطا، **TOTP 2FA**، محافظت SSRF همراه با پین کردن DNS، بررسی هدر مخفی وبهوک و سقف حجم `1 MB`.
- **نصب آسان روی cPanel و VPS:** نصب‌کننده‌ی مرورگر (فقط HTTPS) در `/installer/` و دستور CLI (`php cli/academy.php setup`) همراه با راهنمای گام‌به‌گام فارسی در [`docs/INSTALL-FA.txt`](docs/INSTALL-FA.txt).

### شروع سریع

```bash
cp config/config.sample.php config/config.php
# مقادیر دیتابیس، base_url، رمز مالک، توکن ربات و web_setup_key را وارد کنید

# نصب از طریق مرورگر (روی HTTPS):
# https://academy.example.com/installer/

# یا نصب از طریق SSH:
php cli/academy.php setup
```

پس از نصب موفق، از `config/config.php` (همراه با `app_key` تولیدشده) بکاپ خصوصی بگیرید، Cron Job پنج‌دقیقه‌ای (`cron/cron.php`) را تنظیم کنید و برای امنیت بیشتر پوشه‌های `public/installer/` و `public/install/` را حذف کنید.

### سازنده و لایسنس

منتشرشده تحت لایسنس **MIT** — طراحی و توسعه توسط **Trueamin** ([github.com/Trueamin](https://github.com/Trueamin)).

</div>
