# Security Policy

## Supported Version

| Version | Status |
| --- | --- |
| `1.3.4` (AcademyOS Public Edition) | Actively maintained |

## Security Architecture

- **Database safety:** All queries route through `App\Core\DB` PDO wrappers using prepared statements (`ATTR_EMULATE_PREPARES => false`).
- **Secrets at rest:** Bot tokens, AI API keys, payment merchant IDs, and TOTP secrets are encrypted with **AES-256-GCM** using `app_key` (`src/Core/Security.php`).
- **Admin authentication:** `password_hash` / `password_verify` with dummy-hash timing mitigation, account lockout after 5 failed attempts, **TOTP 2FA** with replay protection (`totp_last_step`), SHA-256 hashed session tokens, `HttpOnly`/`SameSite=Strict` cookies, and CSRF validation on POST requests.
- **Webhook & Mini App verification:** Telegram webhooks verify `X-Telegram-Bot-Api-Secret-Token` with `hash_equals` and a 1 MB payload cap (`public/webhook.php`). The Career Mini App validates Telegram `initData` HMAC-SHA256 (`WebAppData`) with `auth_date` expiry (`public/career/api.php`).
- **SSRF protection:** Outbound AI/code-runner requests pass through `App\Core\ServiceUrl`, enforcing HTTPS, rejecting private/reserved IP ranges, disabling redirects/proxies, and pinning DNS resolution via `CURLOPT_RESOLVE`.
- **Browser hardening:** `Content-Security-Policy`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`, and `Cache-Control: no-store` headers. Note: the admin panel CSP allows `'unsafe-inline'` for `style-src` to support embedded layout styling; scripts remain strict.
- **Deployment hygiene:** Keep `config/config.php` out of version control, remove `public/installer/` and `public/install/` after initial setup, and restrict the web document root to `public/` whenever possible.

## Reporting a Vulnerability

Please do not open public issues for active security vulnerabilities. Report them privately via GitHub Security Advisories on the repository page so they can be triaged and patched before disclosure.
