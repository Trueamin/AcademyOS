# AcademyOS Architecture Overview

Crafted by **Trueamin** ([github.com/Trueamin](https://github.com/Trueamin)).

## High-Level Flow

```text
Telegram Bot API ──POST──▶ public/webhook.php ──▶ App\Bot\Kernel ──▶ 14 Bot Modules
Telegram Mini App ─POST──▶ public/career/api.php (HMAC WebAppData) ─▶ CareerInterview / Gamify / Mastery
API Clients ───────GET───▶ public/api/v1/index.php (Bearer SHA-256) ─▶ Read-only me / progress
Admin Browser ─────HTTP──▶ public/admin/index.php (RBAC + CSRF + TOTP) ▶ Terminal & CRUD Views
cPanel / System Cron ────▶ cron/cron.php (CLI-only, 5 min) ─────────▶ Reminders, Expiry, Backups
                                    │
                                    ▼
                        MySQL / MariaDB (48 Tables, InnoDB, utf8mb4)
                        + AES-256-GCM encrypted secrets in `settings`
```

## Bot Modules (`src/Bot/Modules/`)

| Module | Responsibility |
| --- | --- |
| `MenuModule` | Main keyboard navigation & routing |
| `StartModule` | Onboarding, account creation & language selection |
| `PlacementModule` | Adaptive placement quiz assigning initial skill level |
| `PathsModule` | Learning path discovery & enrollment |
| `LessonModule` | Interactive lesson delivery, resources & mastery tracking |
| `PracticeModule` | Hands-on coding/theory exercises with attempts log |
| `ReviewModule` | Spaced-repetition review reminders for weak concepts |
| `ChallengeModule` | Timed algorithmic & debugging challenges + leaderboards |
| `GameModule` | Interactive terminal-themed learning mini-games |
| `ProjectModule` | Multi-step guided projects & instructor submission queue |
| `AiModule` | AI tutor via `OpenAiCompatible` or `AnthropicProvider` |
| `ProfileModule` | XP, streaks, achievements, missions & certificates |
| `ShopModule` | Plans, path unlocks, wallet ledger, coupons & Zarinpal gateway |
| `ApiModule` | Self-service API token issuance (up to 5 SHA-256 hashed tokens) |

## Service Layer (`src/Services/`)

- **AI Providers (`Services/Ai/`):** `OpenAiCompatible`, `AnthropicProvider`, shared SSRF-hardened `Http` client.
- **Code Execution (`Services/Runner/`):** `Judge0Runner`, `PistonRunner`, unified `Runner` interface.
- **Payments (`Services/Payment/`):** `ZarinpalGateway` implementing `PaymentGateway` (amount in Toman, gateway verification in Rial).
- **Operations:** `Backup` & `BackupDelivery` (checksummed archives with `key` fingerprint check), `Broadcast` queue, `Reports`, `Access`, `Events`, `Catalog`, `Gamify`, `Learn`, `Mastery`, `Projects`, `CareerInterview`.

## Database Schema (`database/schema.sql` — 48 Tables)

- **System, Security & Telemetry:** `settings`, `admins`, `admin_sessions`, `api_tokens`, `users`, `user_states`, `user_skills`, `processed_updates`, `rate_limits`, `logs`, `audit_log`, `cron_runs`, `backups`, `user_activity`.
- **Curriculum & Progress:** `paths`, `concepts`, `chapters`, `lessons`, `lesson_resources`, `exercises`, `placement_questions`, `user_paths`, `user_lessons`, `exercise_attempts`, `user_concepts`.
- **AI & Memory:** `ai_messages`, `ai_usage`, `user_memory`.
- **Gamification & Projects:** `xp_log`, `challenges`, `challenge_submissions`, `contests`, `achievements`, `user_achievements`, `missions`, `user_missions`, `projects`, `project_steps`, `user_projects`, `project_submissions`.
- **Commerce & Messaging:** `plans`, `subscriptions`, `user_path_access`, `coupons`, `transactions`, `wallet_tx`, `broadcasts`, `broadcast_queue`.
