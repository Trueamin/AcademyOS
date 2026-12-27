<?php
declare(strict_types=1);

namespace App\Admin;

use App\Core\DB;
use App\Core\Settings;
use App\Services\Gamify;

/**
 * Server side of the in-panel Linux-style terminal. Every command is a real, whitelisted
 * operation on real data — there is no shell access. Write commands (ban/unban/xp) need admin rights
 * and are written to the audit log.
 */
final class Terminal
{
    private const PAGES = [
        'dashboard' => 'داشبورد', 'users' => 'کاربران', 'paths' => 'مسیرها', 'chapters' => 'فصل‌ها', 'lessons' => 'درس‌ها',
        'exercises' => 'تمرین‌ها', 'concepts' => 'مفاهیم', 'resources' => 'منابع', 'placement' => 'آزمون تعیین سطح', 'settings' => 'تنظیمات', 'logs' => 'لاگ‌ها',
    ];

    /** @var array<int,array{c:string,t:string}> */
    private array $out = [];
    private ?string $goto = null;

    /** Static pages + custom pages registered in config/admin_pages.php + every CRUD resource. */
    private static function pages(): array
    {
        $p = self::PAGES;
        foreach (App::extraPages() as $k => $x) {
            $p[$k] = $x[1];
        }
        foreach (Resources::all() as $k => $r) {
            $p[$k] = $r['title'];
        }
        return $p;
    }

    public static function commandNames(): array
    {
        return ['help', 'whoami', 'neofetch', 'stats', 'users', 'user', 'paths', 'top', 'logs', 'cron', 'ai', 'reviews', 'challenge', 'ls', 'cd', 'goto', 'ban', 'unban', 'xp', 'date', 'echo', 'clear', 'theme', 'history', 'exit'];
    }

    public function run(string $line): array
    {
        $line = trim($line);
        if ($line === '') {
            return ['lines' => [], 'goto' => null];
        }
        preg_match_all('/"([^"]*)"|(\S+)/u', $line, $m, PREG_SET_ORDER);
        $tok = array_map(fn($x) => $x[2] ?? $x[1], $m);
        $cmd = strtolower(array_shift($tok));

        try {
            match ($cmd) {
                'help', '?' => $this->help(),
                'whoami' => $this->p('ok', App::$admin['username'] . ' (' . App::role() . ')'),
                'neofetch' => $this->neofetch(),
                'stats' => $this->stats(),
                'users' => $this->users($tok),
                'user' => $this->user($tok),
                'paths' => $this->paths(),
                'top' => $this->top($tok),
                'logs' => $this->logs($tok),
                'cron' => $this->cron(),
                'ai' => $this->ai(),
                'reviews' => $this->reviews(),
                'challenge' => $this->challenge($tok),
                'ls' => $this->ls(),
                'cd', 'goto' => $this->go($tok),
                'ban' => $this->ban($tok, true),
                'unban' => $this->ban($tok, false),
                'xp' => $this->xp($tok),
                'date' => $this->p('plain', jdate(time()) . '  (' . date('Y-m-d H:i:s T') . ')'),
                'echo' => $this->p('plain', implode(' ', $tok)),
                'sudo' => $this->p('warn', 'همین الان هم ' . App::role() . ' هستی 😎 — sudo لازم نیست.'),
                'rm' => $this->p('err', 'rm: این‌جا نه! از بخش مدیریت محتوا استفاده کن.'),
                'exit', 'logout' => $this->p('dim', 'برای خروج از دکمهٔ «خروج» بالای صفحه استفاده کن.'),
                default => $this->p('err', "$cmd: دستور پیدا نشد. «help» را امتحان کن."),
            };
        } catch (\Throwable $e) {
            $this->p('err', 'خطا: ' . $e->getMessage());
        }
        return ['lines' => $this->out, 'goto' => $this->goto];
    }

    private function p(string $c, string $t): void
    {
        $this->out[] = ['c' => $c, 't' => $t];
    }

    private function help(): void
    {
        foreach ([
            'help' => 'نمایش این راهنما',
            'stats' => 'آمار کلی آکادمی',
            'users [عبارت]' => 'جست‌وجوی کاربران (نام، یوزرنیم یا آیدی تلگرام)',
            'user <id|@username>' => 'پروفایل و پیشرفت یک کاربر',
            'top [n]' => 'جدول رتبه‌بندی XP',
            'paths' => 'مسیرها و تعداد ثبت‌نام',
            'logs [n]' => 'آخرین خطاها و هشدارها',
            'cron' => 'وضعیت آخرین اجرای وظایف زمان‌بندی‌شده',
            'ai' => 'وضعیت و مصرف مربی هوشمند + اجراکنندهٔ کد',
            'reviews' => 'پروژه‌های منتظر بازبینی',
            'challenge [n]' => 'عملکرد n چالش پرتلاش (پیش‌فرض ۸)',
            'ls / cd <page>' => 'فهرست بخش‌ها / رفتن به یک بخش',
            'ban <id> [دلیل] · unban <id>' => 'مسدود / آزادسازی کاربر (ادمین)',
            'xp <id> <مقدار>' => 'هدیهٔ XP به کاربر (ادمین)',
            'neofetch · whoami · date · echo' => 'اطلاعات سیستم و ابزارهای کوچک',
            'theme <green|amber|cyan|dracula>' => 'تغییر تم  ·  clear: پاک‌کردن صفحه',
        ] as $k => $v) {
            $this->p('plain', sprintf('  %-38s %s', $k, $v));
        }
        $this->p('dim', 'کلیدها: ↑/↓ تاریخچه · Tab تکمیل خودکار · Ctrl+L پاک‌کردن · ` باز/بسته‌کردن ترمینال');
    }

    private function neofetch(): void
    {
        $db = DB::val('SELECT VERSION()');
        $users = (int) DB::val('SELECT COUNT(*) FROM users');
        $lines = [
            ['info', 'academy@' . (parse_url((string) \App\Core\Config::get('base_url', 'localhost'), PHP_URL_HOST) ?: 'localhost')],
            ['dim', '--------------------------------'],
            ['plain', 'OS:       ' . PHP_OS_FAMILY . ' (' . php_uname('m') . ')'],
            ['plain', 'PHP:      ' . PHP_VERSION . ' · ' . PHP_SAPI],
            ['plain', 'DB:       ' . $db],
            ['plain', 'App:      ' . APP_VERSION],
            ['plain', 'Users:    ' . $users],
            ['plain', 'Memory:   ' . round(memory_get_peak_usage(true) / 1048576, 1) . ' MB'],
            ['plain', 'Timezone: ' . date_default_timezone_get()],
            ['plain', 'Bot:      ' . (Settings::get('bot_token') ? '@' . (Settings::get('bot_username') ?: '?') : 'تنظیم نشده')],
        ];
        $art = ["  ┌─────────┐", "  │ >_  PHP │", "  │  🎓     │", "  └─────────┘"];
        foreach ($art as $i => $a) {
            $this->p('ok', $a);
        }
        foreach ($lines as [$c, $t]) {
            $this->p($c, $t);
        }
    }

    private function stats(): void
    {
        $q = fn(string $sql) => (int) DB::val($sql);
        $att = $q('SELECT COUNT(*) FROM exercise_attempts');
        $ok = $q('SELECT COUNT(*) FROM exercise_attempts WHERE is_correct = 1');
        $rows = [
            'کاربران' => $q('SELECT COUNT(*) FROM users'),
            'جدید امروز' => $q('SELECT COUNT(*) FROM users WHERE created_at >= CURDATE()'),
            'فعال ۲۴ ساعت' => $q('SELECT COUNT(*) FROM users WHERE last_seen_at >= NOW() - INTERVAL 1 DAY'),
            'فعال ۳۰ روز' => $q('SELECT COUNT(*) FROM users WHERE last_seen_at >= NOW() - INTERVAL 30 DAY'),
            'ثبت‌نام در مسیر' => $q('SELECT COUNT(*) FROM user_paths'),
            'درس تمام‌شده' => $q("SELECT COUNT(*) FROM user_lessons WHERE status = 'completed'"),
            'تمرین پاسخ‌داده' => $att,
            'نرخ پاسخ درست' => $att ? round($ok / $att * 100) . '٪' : '—',
            'مجموع XP' => $q('SELECT COALESCE(SUM(xp),0) FROM users'),
        ];
        foreach ($rows as $k => $v) {
            $this->p('plain', sprintf('  %s %s', mb_pad($k, 18), $v));
        }
    }

    private function findUser(string $needle): ?array
    {
        $needle = ltrim(trim($needle), '@');
        if (ctype_digit($needle)) {
            return DB::row('SELECT * FROM users WHERE id = ? OR telegram_id = ? LIMIT 1', [(int) $needle, (int) $needle]);
        }
        return DB::row('SELECT * FROM users WHERE username = ? LIMIT 1', [$needle]);
    }

    private function users(array $tok): void
    {
        $q = trim(implode(' ', $tok));
        $rows = $q === ''
            ? DB::all('SELECT id, display_name, username, xp, skill_level, last_seen_at FROM users ORDER BY id DESC LIMIT 10')
            : DB::all('SELECT id, display_name, username, xp, skill_level, last_seen_at FROM users WHERE display_name LIKE ? OR username LIKE ? OR telegram_id = ? ORDER BY xp DESC LIMIT 15', ['%' . $q . '%', '%' . $q . '%', ctype_digit($q) ? (int) $q : 0]);
        if (!$rows) {
            $this->p('warn', 'کاربری پیدا نشد.');
            return;
        }
        foreach ($rows as $u) {
            $this->p('plain', sprintf('  #%-5d %s %-14s %6d XP  %s', $u['id'], mb_pad($u['display_name'], 22), $u['username'] ? '@' . $u['username'] : '-', $u['xp'], $u['skill_level']));
        }
    }

    private function user(array $tok): void
    {
        $u = isset($tok[0]) ? $this->findUser($tok[0]) : null;
        if (!$u) {
            $this->p('err', 'استفاده: user <id|@username>');
            return;
        }
        $lessons = (int) DB::val("SELECT COUNT(*) FROM user_lessons WHERE user_id = ? AND status = 'completed'", [$u['id']]);
        $paths = DB::col('SELECT p.title FROM user_paths up JOIN paths p ON p.id = up.path_id WHERE up.user_id = ?', [$u['id']]);
        $this->p('info', "#{$u['id']}  {$u['display_name']}" . ($u['username'] ? "  @{$u['username']}" : ''));
        $this->p('plain', "  telegram_id : {$u['telegram_id']}");
        $this->p('plain', "  level       : {$u['skill_level']}  (placement: " . ($u['placement_score'] ?? '—') . ')');
        $this->p('plain', "  xp          : {$u['xp']}  (سطح " . Gamify::levelFor((int) $u['xp']) . ")  streak: {$u['streak_current']}");
        $this->p('plain', "  lessons     : $lessons    paths: " . ($paths ? implode(', ', $paths) : '-'));
        $this->p('plain', '  last seen   : ' . jdate($u['last_seen_at']));
        $this->p($u['is_banned'] ? 'err' : 'ok', '  status      : ' . ($u['is_banned'] ? 'BANNED — ' . $u['ban_reason'] : 'active'));
    }

    private function ai(): void
    {
        $on = \App\Services\AiService::enabled();
        $this->p($on ? 'ok' : 'warn', 'مربی AI: ' . ($on ? 'فعال · مدل ' . Settings::get('ai_model') . ' · ' . Settings::get('ai_provider', 'openai') : 'غیرفعال/تنظیم‌نشده'));
        $t = DB::row('SELECT COALESCE(SUM(requests),0) r, COALESCE(SUM(tokens_in+tokens_out),0) tok, COALESCE(SUM(cost_usd),0) c FROM ai_usage WHERE day = CURDATE()');
        $m = DB::row('SELECT COALESCE(SUM(requests),0) r, COALESCE(SUM(cost_usd),0) c FROM ai_usage WHERE day >= CURDATE() - INTERVAL 29 DAY');
        $this->p('plain', sprintf('  امروز: %d پرسش · %d توکن · $%.4f', $t['r'], $t['tok'], $t['c']));
        $this->p('plain', sprintf('  ۳۰ روز: %d پرسش · $%.4f', $m['r'], $m['c']));
        $r = \App\Services\Runner\Runner::isConfigured();
        $this->p($r ? 'ok' : 'warn', 'اجراکنندهٔ کد: ' . ($r ? Settings::get('runner_provider') . ' @ ' . Settings::get('runner_url') : 'غیرفعال'));
    }

    private function reviews(): void
    {
        $n = (int) DB::val("SELECT COUNT(*) FROM project_submissions WHERE status = 'pending'");
        $this->p($n ? 'warn' : 'ok', "$n پروژه منتظر بازبینی");
        foreach (DB::all("SELECT s.id, s.kind, s.created_at, u.display_name, p.title FROM project_submissions s JOIN user_projects up ON up.id = s.user_project_id JOIN projects p ON p.id = up.project_id JOIN users u ON u.id = s.user_id WHERE s.status = 'pending' ORDER BY s.id LIMIT 10") as $r) {
            $this->p('plain', sprintf('  #%-4d %s %s [%s] %s', $r['id'], mb_pad($r['title'], 26), mb_pad($r['display_name'], 16), $r['kind'], time_ago($r['created_at'])));
        }
        if ($n) {
            $this->goto = App::url('reviews');
        }
    }

    private function challenge(array $tok): void
    {
        $n = max(1, min(20, (int) ($tok[0] ?? 8)));
        foreach (DB::all("SELECT ch.title, COUNT(s.id) a, COUNT(DISTINCT s.user_id) u, COUNT(DISTINCT CASE WHEN s.is_correct = 1 THEN s.user_id END) ok
                          FROM challenges ch LEFT JOIN challenge_submissions s ON s.challenge_id = ch.id GROUP BY ch.id, ch.title ORDER BY a DESC LIMIT " . $n) as $r) {
            $rate = $r['u'] ? (int) round($r['ok'] / $r['u'] * 100) : 0;
            $this->p('plain', sprintf('  %s %s %3d%%  (%d تلاش)', mb_pad($r['title'], 26), abar($rate, 10), $rate, $r['a']));
        }
    }

    private function paths(): void
    {
        $max = max(1, (int) DB::val('SELECT MAX(c) FROM (SELECT COUNT(*) c FROM user_paths GROUP BY path_id) t'));
        foreach (DB::all("SELECT p.id, p.title, p.status, (SELECT COUNT(*) FROM user_paths up WHERE up.path_id = p.id) AS n,
                          (SELECT COUNT(*) FROM lessons l JOIN chapters c ON c.id = l.chapter_id WHERE c.path_id = p.id) AS lessons
                          FROM paths p ORDER BY n DESC, p.sort") as $p) {
            $this->p($p['status'] === 'published' ? 'plain' : 'dim', sprintf('  %s %s %3d ثبت‌نام · %d درس%s', mb_pad($p['title'], 26), abar($p['n'] / $max * 100, 12), $p['n'], $p['lessons'], $p['status'] === 'published' ? '' : '  [draft]'));
        }
    }

    private function top(array $tok): void
    {
        $n = max(1, min(25, (int) ($tok[0] ?? 10)));
        foreach (DB::all('SELECT display_name, username, xp FROM users WHERE is_banned = 0 ORDER BY xp DESC LIMIT ' . $n) as $i => $u) {
            $this->p($i < 3 ? 'ok' : 'plain', sprintf('  %2d. %s %6d XP', $i + 1, mb_pad($u['display_name'], 24), $u['xp']));
        }
    }

    private function logs(array $tok): void
    {
        $n = max(1, min(30, (int) ($tok[0] ?? 10)));
        $rows = DB::all("SELECT level, message, created_at FROM logs WHERE level IN ('warning','error','critical') ORDER BY id DESC LIMIT " . $n);
        if (!$rows) {
            $this->p('ok', 'هیچ خطا یا هشداری ثبت نشده ✔');
        }
        foreach ($rows as $r) {
            $this->p($r['level'] === 'warning' ? 'warn' : 'err', sprintf('[%s] %s: %s', substr($r['created_at'], 5, 11), strtoupper($r['level']), mb_substr($r['message'], 0, 110)));
        }
    }

    private function cron(): void
    {
        $rows = DB::all('SELECT task, status, message, started_at FROM cron_runs ORDER BY id DESC LIMIT 6');
        if (!$rows) {
            $this->p('warn', 'cron هنوز هیچ‌بار اجرا نشده. به راهنمای README (بخش Cron) مراجعه کن.');
        }
        foreach ($rows as $r) {
            $this->p($r['status'] === 'ok' ? 'ok' : 'err', sprintf('  %-12s %-6s %s  %s', $r['task'], $r['status'], time_ago($r['started_at']), mb_substr((string) $r['message'], 0, 60)));
        }
    }

    private function ls(): void
    {
        foreach (self::pages() as $k => $v) {
            $this->p('info', sprintf('  drwxr-xr-x  %-12s # %s', $k . '/', $v));
        }
    }

    private function go(array $tok): void
    {
        $page = $tok[0] ?? '';
        if (!isset(self::pages()[$page])) {
            $this->p('err', 'بخش نامعتبر. «ls» را بزن.');
            return;
        }
        $this->goto = App::url($page);
        $this->p('dim', "→ cd $page/");
    }

    private function ban(array $tok, bool $ban): void
    {
        if (!App::isAdmin() && App::role() !== 'support') {
            $this->p('err', 'دسترسی کافی نداری.');
            return;
        }
        $u = isset($tok[0]) ? $this->findUser($tok[0]) : null;
        if (!$u) {
            $this->p('err', 'استفاده: ' . ($ban ? 'ban' : 'unban') . ' <id|@username>' . ($ban ? ' [دلیل]' : ''));
            return;
        }
        $reason = $ban ? mb_substr(trim(implode(' ', array_slice($tok, 1))), 0, 250) : null;
        DB::update('users', ['is_banned' => $ban ? 1 : 0, 'ban_reason' => $ban ? ($reason ?: null) : null], 'id = ?', [$u['id']]);
        App::audit($ban ? 'ban' : 'unban', 'users', $u['id'], $reason);
        $this->p('ok', ($ban ? 'مسدود شد: ' : 'آزاد شد: ') . $u['display_name']);
    }

    private function xp(array $tok): void
    {
        if (!App::isAdmin()) {
            $this->p('err', 'فقط ادمین می‌تواند XP بدهد.');
            return;
        }
        $u = isset($tok[0]) ? $this->findUser($tok[0]) : null;
        $amount = (int) ($tok[1] ?? 0);
        if (!$u || $amount < 1 || $amount > 10000) {
            $this->p('err', 'استفاده: xp <id|@username> <۱ تا ۱۰۰۰۰>');
            return;
        }
        $r = Gamify::award((int) $u['id'], $amount, 'admin', 'admin', (int) App::$admin['id']);
        App::audit('xp', 'users', $u['id'], "+$amount");
        $this->p('ok', "+$amount XP → {$u['display_name']} (اکنون {$r['xp']} XP)");
    }
}
