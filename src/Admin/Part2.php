<?php
declare(strict_types=1);

namespace App\Admin;

use App\Bot\Telegram;
use App\Core\Config;
use App\Core\DB;
use App\Core\Security;
use App\Core\Settings;
use App\Services\AiService;
use App\Services\Ai\AiException;
use App\Services\Projects;
use App\Services\Runner\Runner;
use App\Services\Runner\RunnerException;

/** Admin pages added by Part 2 (registered in config/admin_pages.php). */
final class Part2
{
    private static function urlOk(string $u): bool
    {
        if ($u==='') return true;
        try { \App\Core\ServiceUrl::options($u);return true; } catch (\DomainException) { return false; }
    }

    /* ============================ AI ============================ */

    public static function ai(string $a): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $do = App::post('do');
            if ($do === 'save') {
                $base = trim(App::post('ai_base_url'));
                $provider = App::post('ai_provider') === 'anthropic' ? 'anthropic' : 'openai';
                if (!self::urlOk($base)) {
                    App::flash('err', 'Base URL باید با http:// یا https:// شروع شود.');
                    App::redirect(App::url('ai'));
                }
                Settings::set('ai_enabled', App::post('ai_enabled') === '1' ? '1' : '0');
                Settings::set('ai_provider', $provider);
                Settings::set('ai_base_url', rtrim($base, '/'));
                Settings::set('ai_model', mb_substr(trim(App::post('ai_model')), 0, 80));
                $key = trim(App::post('ai_api_key'));
                if ($key !== '') {
                    Settings::set('ai_api_key', mb_substr($key, 0, 300), true);
                }
                Settings::set('ai_system_prompt', mb_substr(trim(App::post('ai_system_prompt')), 0, 4000));
                Settings::set('ai_daily_limit', (string) max(0, min(1000, (int) App::post('ai_daily_limit'))));
                Settings::set('ai_max_input', (string) max(200, min(10000, (int) App::post('ai_max_input', '3000'))));
                Settings::set('ai_max_output_tokens', (string) max(100, min(4000, (int) App::post('ai_max_output_tokens', '700'))));
                foreach (['ai_price_in', 'ai_price_out'] as $k) {
                    Settings::set($k, (string) max(0, min(1000, (float) str_replace(',', '.', App::post($k, '0')))));
                }
                App::audit('settings', 'settings', 'ai');
                App::flash('ok', 'تنظیمات هوش مصنوعی ذخیره شد.');
            } elseif ($do === 'test') {
                if ((string) Settings::get('ai_api_key', '') === '' || (string) Settings::get('ai_model', '') === '') {
                    App::flash('err', 'ابتدا مدل و کلید API را ذخیره کن.');
                } else {
                    try {
                        $r = AiService::provider()->chat('Reply with the single word: ok', [['role' => 'user', 'content' => 'ping']], 20);
                        App::flash('ok', 'اتصال موفق ✔ — پاسخ مدل: «' . mb_substr($r['text'], 0, 60) . '» · توکن ورودی/خروجی: ' . $r['tokens_in'] . '/' . $r['tokens_out']);
                    } catch (AiException $e) {
                        App::flash('err', 'اتصال ناموفق: ' . mb_substr($e->getMessage(), 0, 250));
                    }
                }
            }
            App::redirect(App::url('ai'));
        }

        $series = [];
        $rows = [];
        foreach (DB::all('SELECT day, SUM(requests) r, SUM(tokens_in) ti, SUM(tokens_out) tout, SUM(cost_usd) cost FROM ai_usage WHERE day >= CURDATE() - INTERVAL 29 DAY GROUP BY day') as $r) {
            $rows[$r['day']] = $r;
        }
        for ($i = 29; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i days"));
            $series[] = ['d' => $d, 'v' => (int) ($rows[$d]['r'] ?? 0)];
        }
        $tot = DB::row('SELECT COALESCE(SUM(requests),0) r, COALESCE(SUM(tokens_in),0) ti, COALESCE(SUM(tokens_out),0) tout, COALESCE(SUM(cost_usd),0) cost, COUNT(DISTINCT user_id) u FROM ai_usage WHERE day >= CURDATE() - INTERVAL 29 DAY');
        $today = DB::row('SELECT COALESCE(SUM(requests),0) r, COUNT(DISTINCT user_id) u FROM ai_usage WHERE day = CURDATE()');
        $top = DB::all('SELECT u.id, u.display_name, SUM(a.requests) r FROM ai_usage a JOIN users u ON u.id = a.user_id WHERE a.day >= CURDATE() - INTERVAL 29 DAY GROUP BY u.id, u.display_name ORDER BY r DESC LIMIT 5');
        App::view('ai', [
            'title' => 'هوش مصنوعی', 'series' => $series, 'tot' => $tot, 'today' => $today, 'top' => $top,
            's' => [
                'enabled' => Settings::bool('ai_enabled'), 'provider' => (string) Settings::get('ai_provider', 'openai'),
                'base_url' => (string) Settings::get('ai_base_url', ''), 'model' => (string) Settings::get('ai_model', ''),
                'key' => Settings::get('ai_api_key') ? Security::mask((string) Settings::get('ai_api_key')) : '',
                'prompt' => (string) Settings::get('ai_system_prompt', ''), 'default_prompt' => AiService::DEFAULT_PROMPT,
                'limit' => Settings::int('ai_daily_limit', 10), 'max_in' => Settings::int('ai_max_input', 3000), 'max_out' => Settings::int('ai_max_output_tokens', 700),
                'price_in' => (string) Settings::get('ai_price_in', '0'), 'price_out' => (string) Settings::get('ai_price_out', '0'),
            ],
        ]);
    }

    /* ============================ Runner ============================ */

    public static function runner(string $a): void
    {
        $result = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $do = App::post('do');
            if ($do === 'save') {
                $url = trim(App::post('runner_url'));
                $prov = in_array(App::post('runner_provider'), ['piston', 'judge0'], true) ? App::post('runner_provider') : 'none';
                if (!self::urlOk($url) || ($prov !== 'none' && $url === '')) {
                    App::flash('err', 'آدرس سرویس اجرا معتبر نیست (باید با http:// یا https:// شروع شود).');
                    App::redirect(App::url('runner'));
                }
                Settings::set('runner_provider', $prov);
                Settings::set('runner_url', rtrim($url, '/'));
                $key = trim(App::post('runner_key'));
                if ($key !== '') {
                    Settings::set('runner_key', mb_substr($key, 0, 300), true);
                }
                Settings::set('runner_timeout_ms', (string) max(1000, min(10000, (int) App::post('runner_timeout_ms', '3000'))));
                App::audit('settings', 'settings', 'runner');
                App::flash('ok', 'تنظیمات اجراکننده ذخیره شد.');
                App::redirect(App::url('runner'));
            }
            if ($do === 'test') {
                $lang = isset(Runner::LANGUAGES[App::post('lang')]) ? App::post('lang') : 'python';
                $code = mb_substr(App::post('code'), 0, 3000);
                if (!Runner::isConfigured()) {
                    App::flash('err', 'ابتدا اجراکننده را تنظیم و ذخیره کن.');
                } else {
                    try {
                        $result = Runner::runOnce($lang, $code, mb_substr(App::post('stdin'), 0, 1000));
                        $result['lang'] = $lang;
                    } catch (RunnerException $e) {
                        App::flash('err', 'اجرا ناموفق: ' . mb_substr($e->getMessage(), 0, 250));
                    }
                }
            }
        }
        App::view('runner', [
            'title' => 'اجرای کد', 'result' => $result,
            's' => [
                'provider' => (string) Settings::get('runner_provider', 'none'), 'url' => (string) Settings::get('runner_url', ''),
                'key' => Settings::get('runner_key') ? Security::mask((string) Settings::get('runner_key')) : '',
                'timeout' => Settings::int('runner_timeout_ms', 3000),
            ],
            'last' => $result ? ['code' => App::post('code'), 'stdin' => App::post('stdin'), 'lang' => $result['lang']] : ['code' => "print('hello from the sandbox')", 'stdin' => '', 'lang' => 'python'],
        ]);
    }

    /* ============================ Project review queue ============================ */

    public static function reviews(string $a): void
    {
        if ($a === 'file') {
            self::reviewFile((int) ($_GET['id'] ?? 0));
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = (int) App::post('id');
            $decision = App::post('decision') === 'approve';
            $score = (int) en_num(App::post('score', '0'));
            $res = Projects::review($id, $score, App::post('note'), $decision);
            App::audit('project_review', 'project_submissions', $id, $decision ? 'approve:' . $score : 'changes:' . $score);
            App::flash($res['ok'] ? 'ok' : 'err', $res['ok'] ? ($res['completed'] ? 'پروژه تأیید شد و XP پرداخت شد.' : 'نیاز به اصلاح برای کاربر ثبت و اطلاع‌رسانی شد.') : $res['error']);
            App::redirect(App::url('reviews', ['st' => App::post('st', 'pending')]));
        }
        $st = ($_GET['st'] ?? 'pending') === 'reviewed' ? 'reviewed' : 'pending';
        $rows = DB::all(
            'SELECT s.*, u.display_name, u.username, p.title AS project, p.criteria
             FROM project_submissions s JOIN user_projects up ON up.id = s.user_project_id JOIN projects p ON p.id = up.project_id JOIN users u ON u.id = s.user_id
             WHERE s.status = ? ORDER BY s.id ' . ($st === 'pending' ? 'ASC' : 'DESC') . ' LIMIT 50',
            [$st]
        );
        $counts = ['pending' => (int) DB::val("SELECT COUNT(*) FROM project_submissions WHERE status = 'pending'"), 'reviewed' => (int) DB::val("SELECT COUNT(*) FROM project_submissions WHERE status = 'reviewed'")];
        App::view('reviews', ['title' => 'صف بازبینی پروژه‌ها', 'rows' => $rows, 'st' => $st, 'counts' => $counts]);
    }

    /** Stream an uploaded project file from Telegram through the panel (admin-only; the bot token never reaches the browser). */
    private static function reviewFile(int $id): never
    {
        $s = DB::row("SELECT telegram_file_id, content FROM project_submissions WHERE id = ? AND kind = 'file'", [$id]);
        if (!$s || !$s['telegram_file_id']) {
            http_response_code(404);
            exit('not found');
        }
        $info = Telegram::fromSettings()->call('getFile', ['file_id' => $s['telegram_file_id']]);
        $path = (string) ($info['result']['file_path'] ?? '');
        if (!($info['ok'] ?? false) || $path === '' || !preg_match('~^[A-Za-z0-9_./-]+$~D',$path) || str_contains($path, '..')) {
            http_response_code(502);
            exit('Telegram could not provide this file (it may have expired).');
        }
        $base = rtrim((string) Config::get('telegram.file_base', 'https://api.telegram.org/file'), '/');
        $ch = curl_init($base . '/bot' . Settings::get('bot_token') . '/' . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_MAXFILESIZE => 6 * 1024 * 1024, CURLOPT_FOLLOWLOCATION => false]);
        $data = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        unset($ch);
        if ($data === false || $code !== 200) {
            http_response_code(502);
            exit('download failed');
        }
        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', basename((string) $s['content'])) ?: 'submission';
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . strlen((string) $data));
        echo $data;
        exit;
    }

    /* ============================ Challenge report ============================ */

    public static function challengeReport(string $a): void
    {
        $rows = DB::all(
            "SELECT ch.id, ch.title, ch.type, ch.difficulty, COUNT(s.id) attempts, COUNT(DISTINCT s.user_id) users,
                    COUNT(DISTINCT CASE WHEN s.is_correct = 1 THEN s.user_id END) solvers,
                    AVG(CASE WHEN s.is_correct = 1 THEN s.time_taken_sec END) avg_time
             FROM challenges ch LEFT JOIN challenge_submissions s ON s.challenge_id = ch.id
             WHERE ch.status = 'published' GROUP BY ch.id, ch.title, ch.type, ch.difficulty ORDER BY attempts DESC, ch.id DESC LIMIT 60"
        );
        $top = DB::all(
            'SELECT u.id, u.display_name, COUNT(DISTINCT s.challenge_id) solved, SUM(s.score) pts
             FROM challenge_submissions s JOIN users u ON u.id = s.user_id WHERE s.is_correct = 1 GROUP BY u.id, u.display_name ORDER BY solved DESC, pts DESC LIMIT 10'
        );
        $contests = DB::all("SELECT c.id, c.title, c.starts_at, c.ends_at, c.status, (SELECT COUNT(DISTINCT s.user_id) FROM challenge_submissions s JOIN challenges ch ON ch.id = s.challenge_id WHERE ch.contest_id = c.id) AS players FROM contests c ORDER BY c.starts_at DESC LIMIT 10");
        App::view('chreport', ['title' => 'گزارش چالش‌ها', 'rows' => $rows, 'top' => $top, 'contests' => $contests]);
    }
}
