-- ============================================================
--  Programming Academy — full database schema (all 3 parts)
--  Engine: InnoDB / utf8mb4.  Tables are grouped by the part
--  that owns the logic.  Every table exists from Part 1 so that
--  later parts never need to alter the structure.
-- ============================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------
-- CORE (Part 1)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS settings (
  `key`       VARCHAR(100) NOT NULL PRIMARY KEY,
  `value`     MEDIUMTEXT NULL,
  is_secret   TINYINT(1) NOT NULL DEFAULT 0,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admins (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(40) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  display_name  VARCHAR(80) NOT NULL DEFAULT '',
  role          ENUM('owner','admin','editor','support') NOT NULL DEFAULT 'admin',
  telegram_id   BIGINT NULL,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  failed_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  totp_last_step BIGINT NULL,
  last_login_at DATETIME NULL,
  last_login_ip VARCHAR(45) NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  telegram_id     BIGINT NOT NULL UNIQUE,
  username        VARCHAR(64) NULL,
  first_name      VARCHAR(120) NOT NULL DEFAULT '',
  last_name       VARCHAR(120) NOT NULL DEFAULT '',
  display_name    VARCHAR(120) NOT NULL DEFAULT '',
  language_code   VARCHAR(10) NOT NULL DEFAULT 'fa',
  skill_level     ENUM('beginner','intermediate','advanced') NOT NULL DEFAULT 'beginner',
  self_level      ENUM('none','some','experienced') NULL,
  placement_done  TINYINT(1) NOT NULL DEFAULT 0,
  placement_score TINYINT UNSIGNED NULL,
  goal            VARCHAR(40) NULL,
  interests       TEXT NULL,                       -- JSON array of path category/slug keys
  daily_minutes   SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  onboarding_step VARCHAR(20) NOT NULL DEFAULT 'new',   -- new|goal|interests|time|level|placement|done
  xp              INT UNSIGNED NOT NULL DEFAULT 0,
  streak_current  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  streak_best     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  last_active_date DATE NULL,
  wallet_balance  BIGINT NOT NULL DEFAULT 0,
  referral_code   VARCHAR(12) NULL,
  referred_by     BIGINT UNSIGNED NULL,
  last_review_reminder DATE NULL,
  is_banned       TINYINT(1) NOT NULL DEFAULT 0,
  ban_reason      VARCHAR(255) NULL,
  bot_blocked     TINYINT(1) NOT NULL DEFAULT 0,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_seen_at    DATETIME NULL,
  UNIQUE KEY uq_referral (referral_code),
  KEY idx_xp (xp),
  KEY idx_seen (last_seen_at),
  KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_states (
  user_id    BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  state      VARCHAR(40) NOT NULL DEFAULT '',
  data       MEDIUMTEXT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_skills (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id  BIGINT UNSIGNED NOT NULL,
  skill    VARCHAR(60) NOT NULL,
  level    TINYINT UNSIGNED NOT NULL DEFAULT 1,     -- 1..5
  source   ENUM('placement','lesson','project','manual') NOT NULL DEFAULT 'manual',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_user_skill (user_id, skill)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS processed_updates (
  update_id  BIGINT NOT NULL PRIMARY KEY,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rate_limits (
  `key`        VARCHAR(120) NOT NULL PRIMARY KEY,
  hits         INT UNSIGNED NOT NULL DEFAULT 0,
  window_start INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS logs (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  channel    VARCHAR(30) NOT NULL DEFAULT 'app',
  level      ENUM('debug','info','warning','error','critical') NOT NULL DEFAULT 'info',
  message    VARCHAR(500) NOT NULL,
  context    MEDIUMTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_level (level, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_log (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id   INT UNSIGNED NULL,
  action     VARCHAR(40) NOT NULL,
  entity     VARCHAR(40) NOT NULL,
  entity_id  VARCHAR(40) NULL,
  details    TEXT NULL,
  ip         VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_entity (entity, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cron_runs (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  task        VARCHAR(60) NOT NULL,
  status      ENUM('ok','error') NOT NULL DEFAULT 'ok',
  message     VARCHAR(500) NULL,
  started_at  DATETIME NOT NULL,
  finished_at DATETIME NULL,
  KEY idx_task (task, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- LEARNING CONTENT (Part 1)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS paths (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug        VARCHAR(60) NOT NULL UNIQUE,
  title       VARCHAR(120) NOT NULL,
  subtitle    VARCHAR(200) NOT NULL DEFAULT '',
  description TEXT NULL,
  icon        VARCHAR(16) NOT NULL DEFAULT '📘',
  category    ENUM('language','web','data','security','tools','track') NOT NULL DEFAULT 'language',
  level_from  ENUM('beginner','intermediate','advanced') NOT NULL DEFAULT 'beginner',
  is_free     TINYINT(1) NOT NULL DEFAULT 1,
  price       INT UNSIGNED NOT NULL DEFAULT 0,       -- toman, used by Part 3
  sort        INT NOT NULL DEFAULT 0,
  status      ENUM('draft','published') NOT NULL DEFAULT 'draft',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS concepts (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  path_id     INT UNSIGNED NULL,
  slug        VARCHAR(80) NOT NULL UNIQUE,
  title       VARCHAR(140) NOT NULL,
  description VARCHAR(300) NOT NULL DEFAULT '',
  KEY idx_path (path_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chapters (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  path_id     INT UNSIGNED NOT NULL,
  stage       TINYINT UNSIGNED NOT NULL DEFAULT 1,   -- مرحله
  title       VARCHAR(140) NOT NULL,
  description VARCHAR(300) NOT NULL DEFAULT '',
  level       ENUM('beginner','intermediate','advanced') NOT NULL DEFAULT 'beginner',
  sort        INT NOT NULL DEFAULT 0,
  status      ENUM('draft','published') NOT NULL DEFAULT 'published',
  KEY idx_path (path_id, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lessons (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  chapter_id  INT UNSIGNED NOT NULL,
  concept_id  INT UNSIGNED NULL,
  title       VARCHAR(160) NOT NULL,
  summary     VARCHAR(300) NOT NULL DEFAULT '',
  blocks      MEDIUMTEXT NULL,                       -- JSON array of content blocks
  est_minutes TINYINT UNSIGNED NOT NULL DEFAULT 10,
  xp_reward   SMALLINT UNSIGNED NOT NULL DEFAULT 20,
  sort        INT NOT NULL DEFAULT 0,
  status      ENUM('draft','published') NOT NULL DEFAULT 'published',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_chapter (chapter_id, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lesson_resources (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lesson_id INT UNSIGNED NOT NULL,
  title     VARCHAR(160) NOT NULL,
  url       VARCHAR(500) NOT NULL,
  type      ENUM('article','video','docs','file','tool') NOT NULL DEFAULT 'article',
  sort      INT NOT NULL DEFAULT 0,
  KEY idx_lesson (lesson_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exercises (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lesson_id     INT UNSIGNED NULL,
  concept_id    INT UNSIGNED NULL,
  type          ENUM('mcq','tf','short','code','debug') NOT NULL DEFAULT 'mcq',
  question      TEXT NOT NULL,
  options       TEXT NULL,                           -- JSON array (mcq)
  answer        TEXT NULL,                           -- mcq: 1-based index; tf: true|false; short: accepted answers, one per line
  explanation   TEXT NULL,
  hints         TEXT NULL,                           -- JSON array
  difficulty    TINYINT UNSIGNED NOT NULL DEFAULT 2, -- 1..5
  xp            SMALLINT UNSIGNED NOT NULL DEFAULT 5,
  language      VARCHAR(20) NULL,                    -- code/debug (Part 2)
  starter_code  MEDIUMTEXT NULL,                     -- code/debug (Part 2)
  tests         MEDIUMTEXT NULL,                     -- JSON tests for code (Part 2)
  sort          INT NOT NULL DEFAULT 0,
  status        ENUM('draft','published') NOT NULL DEFAULT 'published',
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_lesson (lesson_id, sort),
  KEY idx_concept (concept_id, difficulty)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS placement_questions (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  topic       VARCHAR(40) NOT NULL DEFAULT 'general',
  question    TEXT NOT NULL,
  options     TEXT NOT NULL,                         -- JSON array
  answer      TINYINT UNSIGNED NOT NULL DEFAULT 1,   -- 1-based
  explanation VARCHAR(400) NULL,
  difficulty  TINYINT UNSIGNED NOT NULL DEFAULT 1,   -- 1 easy, 2 medium, 3 hard
  status      ENUM('draft','published') NOT NULL DEFAULT 'published'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_paths (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id           BIGINT UNSIGNED NOT NULL,
  path_id           INT UNSIGNED NOT NULL,
  status            ENUM('active','paused','completed') NOT NULL DEFAULT 'active',
  start_level       ENUM('beginner','intermediate','advanced') NOT NULL DEFAULT 'beginner',
  current_lesson_id INT UNSIGNED NULL,
  started_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_activity_at  DATETIME NULL,
  completed_at      DATETIME NULL,
  UNIQUE KEY uq_user_path (user_id, path_id),
  KEY idx_path (path_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_lessons (
  user_id      BIGINT UNSIGNED NOT NULL,
  lesson_id    INT UNSIGNED NOT NULL,
  status       ENUM('started','completed') NOT NULL DEFAULT 'started',
  best_score   TINYINT UNSIGNED NOT NULL DEFAULT 0,  -- percent
  attempts     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  completed_at DATETIME NULL,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, lesson_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exercise_attempts (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     BIGINT UNSIGNED NOT NULL,
  exercise_id INT UNSIGNED NOT NULL,
  lesson_id   INT UNSIGNED NULL,
  is_correct  TINYINT(1) NOT NULL DEFAULT 0,
  answer      TEXT NULL,
  hints_used  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_user_ex (user_id, exercise_id),
  KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Spaced-repetition state per user per concept (logic: Part 1 records, Part 2 reviews)
CREATE TABLE IF NOT EXISTS user_concepts (
  user_id          BIGINT UNSIGNED NOT NULL,
  concept_id       INT UNSIGNED NOT NULL,
  mastery          TINYINT UNSIGNED NOT NULL DEFAULT 0,   -- 0..100
  ease             DECIMAL(4,2) NOT NULL DEFAULT 2.50,
  interval_days    INT UNSIGNED NOT NULL DEFAULT 0,
  repetitions      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  lapses           SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  correct_count    INT UNSIGNED NOT NULL DEFAULT 0,
  wrong_count      INT UNSIGNED NOT NULL DEFAULT 0,
  due_at           DATETIME NULL,
  last_reviewed_at DATETIME NULL,
  PRIMARY KEY (user_id, concept_id),
  KEY idx_due (user_id, due_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS xp_log (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    BIGINT UNSIGNED NOT NULL,
  amount     INT NOT NULL,
  reason     VARCHAR(40) NOT NULL,
  ref_type   VARCHAR(30) NULL,
  ref_id     INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_user (user_id, created_at),
  KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- AI MENTOR (Part 2)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ai_messages (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     BIGINT UNSIGNED NOT NULL,
  context_type VARCHAR(20) NOT NULL DEFAULT 'free',   -- free|lesson|exercise|project|code_review
  context_id  INT UNSIGNED NULL,
  role        ENUM('user','assistant') NOT NULL,
  content     MEDIUMTEXT NOT NULL,
  tokens_in   INT UNSIGNED NOT NULL DEFAULT 0,
  tokens_out  INT UNSIGNED NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_user (user_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_usage (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    BIGINT UNSIGNED NOT NULL,
  day        DATE NOT NULL,
  requests   INT UNSIGNED NOT NULL DEFAULT 0,
  tokens_in  INT UNSIGNED NOT NULL DEFAULT 0,
  tokens_out INT UNSIGNED NOT NULL DEFAULT 0,
  cost_usd   DECIMAL(10,5) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_user_day (user_id, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_memory (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    BIGINT UNSIGNED NOT NULL,
  kind       ENUM('weakness','strength','note','preference') NOT NULL DEFAULT 'note',
  concept_id INT UNSIGNED NULL,
  content    VARCHAR(500) NOT NULL,
  weight     TINYINT UNSIGNED NOT NULL DEFAULT 1,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_user (user_id, kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- CHALLENGES, GAMIFICATION (Part 2)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS challenges (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug         VARCHAR(80) NOT NULL UNIQUE,
  title        VARCHAR(160) NOT NULL,
  type         ENUM('daily','weekly','algorithm','logic','debug','contest') NOT NULL DEFAULT 'algorithm',
  language     VARCHAR(20) NULL,
  difficulty   TINYINT UNSIGNED NOT NULL DEFAULT 2,
  question     TEXT NOT NULL,
  answer_type  ENUM('text','mcq','code') NOT NULL DEFAULT 'text',
  options      TEXT NULL,
  answer       TEXT NULL,
  starter_code MEDIUMTEXT NULL,
  tests        MEDIUMTEXT NULL,
  hints        TEXT NULL,
  time_limit_sec INT UNSIGNED NOT NULL DEFAULT 0,
  xp           SMALLINT UNSIGNED NOT NULL DEFAULT 20,
  starts_at    DATETIME NULL,
  ends_at      DATETIME NULL,
  contest_id   INT UNSIGNED NULL,
  status       ENUM('draft','published') NOT NULL DEFAULT 'published',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_type (type, status, starts_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS challenge_submissions (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      BIGINT UNSIGNED NOT NULL,
  challenge_id INT UNSIGNED NOT NULL,
  answer       MEDIUMTEXT NULL,
  is_correct   TINYINT(1) NOT NULL DEFAULT 0,
  score        INT NOT NULL DEFAULT 0,
  time_taken_sec INT UNSIGNED NOT NULL DEFAULT 0,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_user_ch (user_id, challenge_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contests (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title     VARCHAR(160) NOT NULL,
  description TEXT NULL,
  starts_at DATETIME NOT NULL,
  ends_at   DATETIME NOT NULL,
  status    ENUM('draft','published','finished') NOT NULL DEFAULT 'draft'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS achievements (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code        VARCHAR(50) NOT NULL UNIQUE,
  title       VARCHAR(120) NOT NULL,
  description VARCHAR(300) NOT NULL DEFAULT '',
  icon        VARCHAR(16) NOT NULL DEFAULT '🏅',
  metric      VARCHAR(40) NOT NULL,                  -- lessons_completed|exercises_correct|streak|xp|projects_completed|challenges_solved|paths_completed
  threshold   INT UNSIGNED NOT NULL DEFAULT 1,
  xp_reward   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  sort        INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_achievements (
  user_id        BIGINT UNSIGNED NOT NULL,
  achievement_id INT UNSIGNED NOT NULL,
  earned_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, achievement_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS missions (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code       VARCHAR(50) NOT NULL UNIQUE,
  title      VARCHAR(160) NOT NULL,
  type       ENUM('daily','weekly') NOT NULL DEFAULT 'daily',
  metric     VARCHAR(40) NOT NULL,
  target     INT UNSIGNED NOT NULL DEFAULT 1,
  xp_reward  SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  is_active  TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_missions (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      BIGINT UNSIGNED NOT NULL,
  mission_id   INT UNSIGNED NOT NULL,
  period_key   VARCHAR(12) NOT NULL,                 -- 2026-12-20 or 2026-W51
  progress     INT UNSIGNED NOT NULL DEFAULT 0,
  completed_at DATETIME NULL,
  UNIQUE KEY uq_user_mission (user_id, mission_id, period_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- PROJECTS (Part 2)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS projects (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  path_id     INT UNSIGNED NULL,
  slug        VARCHAR(80) NOT NULL UNIQUE,
  title       VARCHAR(160) NOT NULL,
  description TEXT NULL,
  skills_required TEXT NULL,                          -- lines
  criteria    TEXT NULL,                              -- lines (evaluation rubric)
  expected_output TEXT NULL,
  difficulty  TINYINT UNSIGNED NOT NULL DEFAULT 2,
  min_level   ENUM('beginner','intermediate','advanced') NOT NULL DEFAULT 'beginner',
  xp_reward   SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  sort        INT NOT NULL DEFAULT 0,
  status      ENUM('draft','published') NOT NULL DEFAULT 'published'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_steps (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id INT UNSIGNED NOT NULL,
  title      VARCHAR(160) NOT NULL,
  body       TEXT NULL,
  sort       INT NOT NULL DEFAULT 0,
  KEY idx_project (project_id, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_projects (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      BIGINT UNSIGNED NOT NULL,
  project_id   INT UNSIGNED NOT NULL,
  status       ENUM('in_progress','submitted','needs_changes','completed') NOT NULL DEFAULT 'in_progress',
  current_step INT UNSIGNED NOT NULL DEFAULT 1,
  started_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at DATETIME NULL,
  UNIQUE KEY uq_user_project (user_id, project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_submissions (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_project_id INT UNSIGNED NOT NULL,
  user_id         BIGINT UNSIGNED NOT NULL,
  kind            ENUM('github','file','code','text') NOT NULL DEFAULT 'github',
  content         MEDIUMTEXT NULL,
  telegram_file_id VARCHAR(200) NULL,
  ai_feedback     MEDIUMTEXT NULL,
  reviewer_note   TEXT NULL,
  score           TINYINT UNSIGNED NULL,
  status          ENUM('pending','reviewed') NOT NULL DEFAULT 'pending',
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_up (user_project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- MONETISATION (Part 3)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS plans (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code           VARCHAR(40) NOT NULL UNIQUE,
  title          VARCHAR(120) NOT NULL,
  description    VARCHAR(400) NOT NULL DEFAULT '',
  price          INT UNSIGNED NOT NULL DEFAULT 0,
  duration_days  INT UNSIGNED NOT NULL DEFAULT 30,
  ai_daily_limit INT UNSIGNED NOT NULL DEFAULT 10,
  unlocks_all_paths TINYINT(1) NOT NULL DEFAULT 1,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  sort           INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subscriptions (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    BIGINT UNSIGNED NOT NULL,
  plan_id    INT UNSIGNED NOT NULL,
  status     ENUM('active','expired','cancelled') NOT NULL DEFAULT 'active',
  starts_at  DATETIME NOT NULL,
  ends_at    DATETIME NOT NULL,
  transaction_id INT UNSIGNED NULL,
  reminded   TINYINT(1) NOT NULL DEFAULT 0,
  KEY idx_user (user_id, status, ends_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_path_access (
  user_id    BIGINT UNSIGNED NOT NULL,
  path_id    INT UNSIGNED NOT NULL,
  source     ENUM('purchase','gift','admin') NOT NULL DEFAULT 'purchase',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, path_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coupons (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code       VARCHAR(40) NOT NULL UNIQUE,
  type       ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
  value      INT UNSIGNED NOT NULL DEFAULT 10,
  max_uses   INT UNSIGNED NOT NULL DEFAULT 0,
  used_count INT UNSIGNED NOT NULL DEFAULT 0,
  valid_until DATETIME NULL,
  is_active  TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS transactions (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    BIGINT UNSIGNED NOT NULL,
  kind       ENUM('plan','path','wallet_topup') NOT NULL,
  item_id    INT UNSIGNED NULL,
  amount     INT UNSIGNED NOT NULL,
  discount   INT UNSIGNED NOT NULL DEFAULT 0,
  coupon_id  INT UNSIGNED NULL,
  gateway    VARCHAR(30) NOT NULL DEFAULT 'zarinpal',
  authority  VARCHAR(100) NULL,
  ref_id     VARCHAR(100) NULL,
  status     ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  meta       TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  paid_at    DATETIME NULL,
  KEY idx_user (user_id),
  order_key CHAR(32) NULL,
  UNIQUE KEY uq_order_key (order_key),
  UNIQUE KEY uq_authority (authority)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wallet_tx (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       BIGINT UNSIGNED NOT NULL,
  amount        BIGINT NOT NULL,
  balance_after BIGINT NOT NULL,
  type          VARCHAR(30) NOT NULL,
  ref           VARCHAR(60) NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS backups (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  filename   VARCHAR(200) NOT NULL,
  size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Part 3 operational tables
CREATE TABLE IF NOT EXISTS user_activity (
 user_id BIGINT UNSIGNED NOT NULL,
 day DATE NOT NULL,
 PRIMARY KEY (user_id, day), KEY idx_day (day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS admin_sessions (
 token_hash CHAR(64) PRIMARY KEY,
 admin_id INT UNSIGNED NOT NULL,
 ip VARCHAR(45) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 expires_at DATETIME NOT NULL,
 KEY idx_admin (admin_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS broadcasts (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 message TEXT NOT NULL,
 audience VARCHAR(30) NOT NULL,
 admin_id INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS broadcast_queue (
 broadcast_id INT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 status ENUM('pending','sending','sent','failed','skipped') NOT NULL DEFAULT 'pending',
 attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 next_attempt DATETIME NULL,
 error VARCHAR(250) NULL,
 PRIMARY KEY (broadcast_id,user_id), KEY idx_pending (status,next_attempt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS api_tokens (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  digest CHAR(64) CHARACTER SET ascii NOT NULL UNIQUE,
  scope ENUM('me','progress','both') NOT NULL,
  expires_at DATETIME NOT NULL,
  INDEX idx_api_user (user_id,expires_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;
