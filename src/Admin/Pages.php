<?php
declare(strict_types=1);

namespace App\Admin;

use App\Bot\Kernel;
use App\Bot\Telegram;
use App\Core\Config;
use App\Core\DB;
use App\Core\Security;
use App\Core\Settings;
use App\Services\Catalog;
use App\Services\Fmt;
use App\Services\Gamify;

/** Non-CRUD admin pages: login, dashboard, users, settings, logs, JSON api. */
final class Pages
{
    /* ============================== LOGIN ============================== */

    public static function login(): void
    {
        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $ip = client_ip();
            if (!Security::csrfValid(App::post('_csrf'))) {
                $error = 'نشست منقضی شده؛ صفحه را دوباره باز کن.';
            } elseif (!Security::rateLimit("login:$ip", 8, 600)) {
                $error = 'تعداد تلاش‌ها زیاد بود. ۱۰ دقیقه بعد دوباره امتحان کن.';
            } else {
                $u = trim(App::post('username'));
                $row = SessionAuth::authenticate($u, App::post('password'), App::post('otp'));
                if ($row) {
                    SessionAuth::start((int)$row['id']);
                    Security::rateReset("login:$ip");
                    App::$admin = $row;
                    App::audit('login', 'admins', $row['id']);
                    App::redirect(App::url('dashboard'));
                }
                $error = 'نام کاربری یا رمز عبور اشتباه است.';
                \App\Core\Log::warning('Admin login failed', ['user' => mb_substr($u, 0, 40), 'ip' => $ip], 'auth');
            }
        }
        App::view('login', ['error' => $error, 'name' => (string) Settings::get('academy_name', 'آکادمی برنامه‌نویسی')], false);
    }

    /* ============================ DASHBOARD ============================ */

    public static function dashboard(): void
    {
        $n = fn(string $sql, array $p = []) => (int) DB::val($sql, $p);
        $users = $n('SELECT COUNT(*) FROM users');
        $att = $n('SELECT COUNT(*) FROM exercise_attempts');
        $ok = $n('SELECT COUNT(*) FROM exercise_attempts WHERE is_correct = 1');
        $stats = [
            'users' => $users,
            'interview_done' => $n("SELECT COUNT(*) FROM (SELECT user_id FROM xp_log WHERE reason='career_interview' AND ref_type='career' GROUP BY user_id HAVING COUNT(DISTINCT ref_id) >= ?) finished", [count(\App\Services\CareerInterview::QUESTIONS)]),
            'new_today' => $n('SELECT COUNT(*) FROM users WHERE created_at >= CURDATE()'),
            'dau' => $n('SELECT COUNT(*) FROM users WHERE last_seen_at >= NOW() - INTERVAL 1 DAY'),
            'wau' => $n('SELECT COUNT(*) FROM users WHERE last_seen_at >= NOW() - INTERVAL 7 DAY'),
            'mau' => $n('SELECT COUNT(*) FROM users WHERE last_seen_at >= NOW() - INTERVAL 30 DAY'),
            'enroll' => $n('SELECT COUNT(*) FROM user_paths'),
            'lessons_done' => $n("SELECT COUNT(*) FROM user_lessons WHERE status = 'completed'"),
            'attempts' => $att,
            'correct_rate' => $att ? (int) round($ok / $att * 100) : 0,
            'avg_xp' => $users ? (int) round($n('SELECT COALESCE(SUM(xp),0) FROM users') / $users) : 0,
            'avg_placement' => (int) round((float) DB::val('SELECT AVG(placement_score) FROM users WHERE placement_score IS NOT NULL')),
            'completed_paths' => $n("SELECT COUNT(*) FROM user_paths WHERE status = 'completed'"),
            'returning' => $users ? (int) round($n('SELECT COUNT(*) FROM users WHERE last_seen_at > created_at + INTERVAL 1 DAY') / $users * 100) : 0,
            'blocked' => $n('SELECT COUNT(*) FROM users WHERE bot_blocked = 1'),
        ];

        $reg = [];
        foreach (DB::all('SELECT DATE(created_at) d, COUNT(*) c FROM users WHERE created_at >= CURDATE() - INTERVAL 13 DAY GROUP BY DATE(created_at)') as $r) {
            $reg[$r['d']] = (int) $r['c'];
        }
        $series = [];
        for ($i = 13; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i days"));
            $series[] = ['d' => $d, 'v' => $reg[$d] ?? 0];
        }

        $paths = DB::all("SELECT p.title, p.icon, COUNT(up.id) enrolled, SUM(up.status='completed') done
                          FROM paths p LEFT JOIN user_paths up ON up.path_id = p.id WHERE p.status='published' GROUP BY p.id ORDER BY enrolled DESC LIMIT 6");
        $levels = DB::all('SELECT skill_level, COUNT(*) c FROM users GROUP BY skill_level');
        $latest = DB::all('SELECT id, display_name, username, skill_level, xp, created_at FROM users ORDER BY id DESC LIMIT 8');

        $health = [
            'php' => PHP_VERSION,
            'db' => (string) DB::val('SELECT VERSION()'),
            'bot' => Settings::get('bot_token') ? '@' . (Settings::get('bot_username') ?: '?') : null,
            'maintenance' => Settings::bool('maintenance'),
            'errors24' => $n("SELECT COUNT(*) FROM logs WHERE level IN ('error','critical') AND created_at >= NOW() - INTERVAL 1 DAY"),
            'cron' => DB::val('SELECT MAX(started_at) FROM cron_runs'),
            'published_paths' => $n("SELECT COUNT(*) FROM paths WHERE status = 'published'"),
            'lessons' => $n("SELECT COUNT(*) FROM lessons WHERE status = 'published'"),
        ];
        App::view('dashboard', compact('stats', 'series', 'paths', 'levels', 'latest', 'health') + ['title' => 'داشبورد']);
    }

    /* ============================== USERS ============================== */

    public static function users(string $a): void
    {
        if ($a === 'view') {
            self::userView((int) ($_GET['id'] ?? 0));
            return;
        }
        if ($a === 'act' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            self::userAction();
            return;
        }
        $where = ['1=1'];
        $params = [];
        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(display_name LIKE ? OR username LIKE ? OR telegram_id = ? OR id = ?)';
            $like = '%' . ltrim($q, '@') . '%';
            array_push($params, $like, $like, ctype_digit($q) ? (int) $q : 0, ctype_digit($q) ? (int) $q : 0);
        }
        $lvl = (string) ($_GET['level'] ?? '');
        if (isset(Catalog::LEVEL_RANK[$lvl])) {
            $where[] = 'skill_level = ?';
            $params[] = $lvl;
        }
        $st = (string) ($_GET['st'] ?? '');
        if ($st === 'banned') {
            $where[] = 'is_banned = 1';
        } elseif ($st === 'active') {
            $where[] = 'last_seen_at >= NOW() - INTERVAL 7 DAY';
        } elseif ($st === 'inactive') {
            $where[] = '(last_seen_at IS NULL OR last_seen_at < NOW() - INTERVAL 30 DAY)';
        }
        $sort = ['xp' => 'xp DESC', 'new' => 'id DESC', 'seen' => 'last_seen_at DESC'][$_GET['sort'] ?? 'new'] ?? 'id DESC';
        $w = implode(' AND ', $where);
        $total = (int) DB::val("SELECT COUNT(*) FROM users WHERE $w", $params);
        $pages = max(1, (int) ceil($total / 25));
        $page = max(1, min($pages, (int) ($_GET['page'] ?? 1)));
        $rows = DB::all("SELECT * FROM users WHERE $w ORDER BY $sort LIMIT 25 OFFSET " . (($page - 1) * 25), $params);
        App::view('users', ['title' => 'کاربران', 'rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'q' => $q, 'level' => $lvl, 'st' => $st, 'sort' => $_GET['sort'] ?? 'new']);
    }

    private static function userView(int $id): void
    {
        $u = DB::row('SELECT * FROM users WHERE id = ?', [$id]);
        if (!$u) {
            App::flash('err', 'کاربر پیدا نشد.');
            App::redirect(App::url('users'));
        }
        $paths = DB::all('SELECT up.*, p.title, p.icon FROM user_paths up JOIN paths p ON p.id = up.path_id WHERE up.user_id = ? ORDER BY up.started_at DESC', [$id]);
        foreach ($paths as &$p) {
            $p['progress'] = \App\Services\Learn::progress($id, (int) $p['path_id']);
        }
        unset($p);
        $xp = DB::all('SELECT * FROM xp_log WHERE user_id = ? ORDER BY id DESC LIMIT 15', [$id]);
        $att = DB::row('SELECT COUNT(*) n, COALESCE(SUM(is_correct),0) ok FROM exercise_attempts WHERE user_id = ?', [$id]);
        $skills = DB::all('SELECT skill, level FROM user_skills WHERE user_id = ? ORDER BY level DESC', [$id]);
        $weak = \App\Services\Mastery::weakest($id, 5);
        $lessons = (int) DB::val("SELECT COUNT(*) FROM user_lessons WHERE user_id = ? AND status = 'completed'", [$id]);
        App::view('user_view', ['title' => 'کاربر #' . $id, 'u' => $u, 'paths' => $paths, 'xp' => $xp, 'att' => $att, 'skills' => $skills, 'weak' => $weak, 'lessons' => $lessons, 'page' => 'users']);
    }

    private static function userAction(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $act = App::post('do');
        $u = DB::row('SELECT * FROM users WHERE id = ?', [$id]);
        $back = App::url('users', ['a' => 'view', 'id' => $id]);
        if (!$u) {
            App::redirect(App::url('users'));
        }
        switch ($act) {
            case 'ban':
                $reason = mb_substr(trim(App::post('reason')), 0, 250);
                DB::update('users', ['is_banned' => 1, 'ban_reason' => $reason ?: null], 'id = ?', [$id]);
                App::audit('ban', 'users', $id, $reason);
                App::flash('ok', 'کاربر مسدود شد.');
                break;
            case 'unban':
                DB::update('users', ['is_banned' => 0, 'ban_reason' => null], 'id = ?', [$id]);
                App::audit('unban', 'users', $id);
                App::flash('ok', 'مسدودیت برداشته شد.');
                break;
            case 'xp':
                $amt = (int) App::post('amount');
                if (!App::isAdmin() || $amt < 1 || $amt > 10000) {
                    App::flash('err', 'مقدار نامعتبر یا دسترسی کافی نیست.');
                    break;
                }
                Gamify::award($id, $amt, 'admin', 'admin', (int) App::$admin['id']);
                App::audit('xp', 'users', $id, "+$amt");
                App::flash('ok', "$amt XP اضافه شد.");
                break;
            case 'reset_placement':
                DB::update('users', ['placement_done' => 0, 'placement_score' => null], 'id = ?', [$id]);
                App::audit('reset_placement', 'users', $id);
                App::flash('ok', 'آزمون تعیین سطح برای کاربر بازنشانی شد.');
                break;
            case 'message':
                $text = trim(App::post('text'));
                if ($text === '' || mb_strlen($text) > 3500) {
                    App::flash('err', 'متن پیام خالی یا بیش از حد طولانی است.');
                    break;
                }
                $res = Telegram::fromSettings()->send((int) $u['telegram_id'], "📩 <b>پیام از آکادمی</b>\n\n" . Fmt::md($text));
                if ($res['ok'] ?? false) {
                    App::audit('message', 'users', $id, mb_substr($text, 0, 200));
                    App::flash('ok', 'پیام ارسال شد.');
                } else {
                    App::flash('err', 'ارسال ناموفق: ' . ($res['description'] ?? 'نامشخص'));
                }
                break;
        }
        App::redirect($back);
    }

    /* ============================= SETTINGS ============================ */

    public static function settings(string $a): void
    {
        $tg = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $do = App::post('do');
            switch ($do) {
                case 'general':
                    Settings::set('academy_name', mb_substr(trim(App::post('academy_name')), 0, 80) ?: 'آکادمی برنامه‌نویسی');
                    Settings::set('welcome_text', mb_substr(trim(App::post('welcome_text')), 0, 1500));
                    Settings::set('maintenance', App::post('maintenance') === '1' ? '1' : '0');
                    App::audit('settings', 'settings', 'general');
                    App::flash('ok', 'تنظیمات عمومی ذخیره شد.');
                    break;
                case 'bot':
                    $token = trim(App::post('bot_token'));
                    if ($token !== '') {
                        if (!preg_match('/^\d{6,}:[A-Za-z0-9_-]{30,}$/', $token)) {
                            App::flash('err', 'قالب توکن ربات نامعتبر است.');
                            break;
                        }
                        $me = (new Telegram($token))->call('getMe');
                        if (!($me['ok'] ?? false)) {
                            App::flash('err', 'توکن توسط تلگرام تأیید نشد: ' . ($me['description'] ?? ''));
                            break;
                        }
                        Settings::set('bot_token', $token, true);
                        Settings::set('bot_username', (string) ($me['result']['username'] ?? ''));
                        App::audit('settings', 'settings', 'bot_token');
                        App::flash('ok', 'توکن تأیید و ذخیره شد: @' . ($me['result']['username'] ?? ''));
                    }
                    $ids = preg_split('/[\s,]+/', trim(App::post('notify_ids')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                    Settings::set('notify_chat_ids', implode(',', array_filter($ids, 'ctype_digit')));
                    break;
                case 'webhook_set':
                    $secret = (string) Settings::get('webhook_secret', '');
                    if ($secret === '') {
                        $secret = Security::randomToken(24);
                        Settings::set('webhook_secret', $secret, true);
                    }
                    $tg = Telegram::fromSettings();
                    $res = $tg->setWebhook(base_url('webhook.php'), $secret);
                    new Kernel($tg);
                    $tg->setCommands(Kernel::allCommands());
                    App::audit('webhook', 'settings', 'set');
                    App::flash(($res['ok'] ?? false) ? 'ok' : 'err', ($res['ok'] ?? false) ? 'Webhook تنظیم شد: ' . base_url('webhook.php') : 'خطا: ' . ($res['description'] ?? ''));
                    break;
                case 'webhook_delete':
                    $res = Telegram::fromSettings()->call('deleteWebhook');
                    App::audit('webhook', 'settings', 'delete');
                    App::flash(($res['ok'] ?? false) ? 'ok' : 'err', ($res['ok'] ?? false) ? 'Webhook حذف شد.' : ($res['description'] ?? 'خطا'));
                    break;
                case 'password':
                    if (Settings::get('admin_totp_'.App::$admin['id'])) { App::flash('err','برای تغییر رمز با TOTP از صفحه امنیت حساب استفاده کنید.'); break; }
                    $cur = App::post('current');
                    $new = App::post('new');
                    if (!password_verify($cur, App::$admin['password_hash'])) {
                        App::flash('err', 'رمز فعلی اشتباه است.');
                    } elseif (strlen($new) < 12 || strlen($new) > 72 || $new !== App::post('confirm')) {
                        App::flash('err', 'رمز جدید باید ۱۲ تا ۷۲ نویسه و مطابق تکرار آن باشد.');
                    } else {
                        DB::update('admins', ['password_hash' => password_hash($new, PASSWORD_DEFAULT)], 'id = ?', [App::$admin['id']]);
                        App::audit('password', 'admins', App::$admin['id']);
                        SessionAuth::revokeOthers((int)App::$admin['id']);
                        session_regenerate_id(true);
                        App::flash('ok', 'رمز عبور تغییر کرد.');
                    }
                    break;
            }
            App::redirect(App::url('settings'));
        }

        $webhook = null;
        $me = null;
        if (Settings::get('bot_token') && ($_GET['check'] ?? '') === '1') {
            $tg = Telegram::fromSettings();
            $webhook = $tg->call('getWebhookInfo');
            $me = $tg->call('getMe');
        }
        App::view('settings', [
            'title' => 'تنظیمات', 'webhook' => $webhook, 'me' => $me,
            's' => [
                'academy_name' => Settings::get('academy_name', 'آکادمی برنامه‌نویسی'),
                'welcome_text' => Settings::get('welcome_text', ''),
                'maintenance' => Settings::bool('maintenance'),
                'bot_token' => Settings::get('bot_token') ? Security::mask((string) Settings::get('bot_token')) : '',
                'bot_username' => Settings::get('bot_username', ''),
                'notify_ids' => Settings::get('notify_chat_ids', ''),
                'webhook_url' => base_url('webhook.php'),
            ],
        ]);
    }

    /* =============================== LOGS ============================== */

    public static function logs(string $a): void
    {
        if ($a === 'clear' && $_SERVER['REQUEST_METHOD'] === 'POST' && App::role() === 'owner') {
            DB::exec('DELETE FROM logs');
            App::audit('clear', 'logs');
            App::flash('ok', 'لاگ‌های دیتابیس پاک شد.');
            App::redirect(App::url('logs'));
        }
        $level = (string) ($_GET['level'] ?? '');
        $where = in_array($level, ['debug', 'info', 'warning', 'error', 'critical'], true) ? 'WHERE level = ' . DB::pdo()->quote($level) : '';
        $rows = DB::all("SELECT * FROM logs $where ORDER BY id DESC LIMIT 150");
        $audit = DB::all('SELECT a.*, ad.username FROM audit_log a LEFT JOIN admins ad ON ad.id = a.admin_id ORDER BY a.id DESC LIMIT 40');
        $file = APP_ROOT . '/storage/logs/app-' . date('Y-m-d') . '.log';
        $tail = is_file($file) ? implode('', array_slice(file($file) ?: [], -40)) : '';
        App::view('logs', ['title' => 'لاگ‌ها', 'rows' => $rows, 'audit' => $audit, 'level' => $level, 'tail' => $tail]);
    }

    /* =============================== API =============================== */

    public static function api(string $a): void
    {
        if ($a === 'term' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $cmd = mb_substr(App::post('cmd'), 0, 300);
            App::json((new Terminal())->run($cmd));
        }
        if ($a === 'complete') {
            App::json(['commands' => Terminal::commandNames()]);
        }
        App::json(['error' => 'bad request'], 400);
    }
}
