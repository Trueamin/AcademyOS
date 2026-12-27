<?php
declare(strict_types=1);

namespace App\Bot\Modules;

use App\Bot\Ctx;
use App\Bot\Kb;
use App\Bot\Module;
use App\Core\DB;
use App\Services\Catalog;
use App\Services\Fmt;
use App\Services\Gamify;
use App\Services\Learn;
use App\Services\Mastery;

/** Learner profile, editable preferences and the progress dashboard. */
final class ProfileModule extends Module
{
    public static function prefix(): string
    {
        return 'pr';
    }

    public function commands(): array
    {
        return ['profile' => \App\Bot\I18n::get('ui297'), 'dashboard' => \App\Bot\I18n::get('ui298')];
    }

    public function onCommand(Ctx $c, string $cmd, string $arg): bool
    {
        if ($cmd === 'profile') {
            $this->profile($c);
            return true;
        }
        if ($cmd === 'dashboard') {
            $this->dashboard($c);
            return true;
        }
        return false;
    }

    public function menuRows(Ctx $c): array
    {
        return [[30, [Kb::btn(\App\Bot\I18n::get('ui299'), 'pr:dash'), Kb::btn(\App\Bot\I18n::get('ui300'), 'pr:p')]]];
    }

    public function callback(Ctx $c, string $action, array $args): void
    {
        $arg = (string) ($args[0] ?? '');
        switch ($action) {
            case 'p': $this->profile($c); break;
            case 'dash': $this->dashboard($c); break;
            case 'g': $this->pickGoal($c); break;
            case 'gs':
                if (isset(\App\Bot\I18n::labels(Catalog::GOALS)[$arg])) {
                    DB::update('users', ['goal' => $arg], 'id = ?', [$c->uid()]);
                }
                $this->profile($c);
                break;
            case 't': $this->pickTime($c); break;
            case 'ts':
                if (isset(\App\Bot\I18n::labels(Catalog::TIMES)[(int) $arg])) {
                    DB::update('users', ['daily_minutes' => (int) $arg], 'id = ?', [$c->uid()]);
                }
                $this->profile($c);
                break;
            case 'i': $this->pickInterests($c); break;
            case 'it':
                $this->toggleInterest($c, $arg);
                break;
        }
    }

    private function profile(Ctx $c): void
    {
        $c->refreshUser();
        $u = $c->user;
        $prog = Gamify::progress((int) $u['xp']);
        $interests = array_map(fn($k) => \App\Bot\I18n::labels(Catalog::INTERESTS)[$k][0] ?? $k, (array) json_dec($u['interests'], []));

        $t = \App\Bot\I18n::get('ui301')
            . '<b>' . Fmt::esc($u['display_name']) . '</b>' . ($u['username'] ? ' (@' . Fmt::esc($u['username']) . ')' : '') . "\n"
            . \App\Bot\I18n::get('ui302') . Fmt::levelLabel($u['skill_level'])
            . ($u['placement_score'] !== null ? \App\Bot\I18n::get('ui303') . fa_num($u['placement_score']) . \App\Bot\I18n::get('ui304') : '') . "\n"
            . \App\Bot\I18n::get('ui305') . Fmt::esc(\App\Bot\I18n::labels(Catalog::GOALS)[$u['goal']] ?? '—') . "\n"
            . \App\Bot\I18n::get('ui306') . ($interests ? implode('، ', array_map([Fmt::class, 'esc'], $interests)) : '—') . "\n"
            . \App\Bot\I18n::get('ui307') . Fmt::esc(\App\Bot\I18n::labels(Catalog::TIMES)[(int) $u['daily_minutes']] ?? fa_num($u['daily_minutes']) . \App\Bot\I18n::get('ui52')) . "\n"
            . \App\Bot\I18n::get('ui181') . fa_num($prog['level']) . ' (' . Gamify::title($prog['level']) . ') · ' . fa_num((int) $u['xp']) . ' XP' . "\n"
            . \App\Bot\I18n::get('ui308') . jdate($u['created_at'], false);

        $skills = DB::all('SELECT skill, level FROM user_skills WHERE user_id = ? ORDER BY level DESC, skill LIMIT 8', [$c->uid()]);
        if ($skills) {
            $t .= \App\Bot\I18n::get('ui309');
            foreach ($skills as $s) {
                $t .= "\n" . str_repeat('●', (int) $s['level']) . str_repeat('○', 5 - (int) $s['level']) . ' ' . Fmt::esc($s['skill']);
            }
        }
        $c->show($t, Kb::rows([
            [Kb::btn(\App\Bot\I18n::get('ui310'), 'pr:g'), Kb::btn(\App\Bot\I18n::get('ui311'), 'pr:i'), Kb::btn(\App\Bot\I18n::get('ui312'), 'pr:t')],
            [Kb::btn(\App\Bot\I18n::get('ui313'), 'pl:start')],
            [Kb::btn(\App\Bot\I18n::get('ui299'), 'pr:dash'), Kb::home()],
        ]));
    }

    private function pickGoal(Ctx $c): void
    {
        $rows = [];
        foreach (\App\Bot\I18n::labels(Catalog::GOALS) as $k => $l) {
            $rows[] = [Kb::btn($l, "pr:gs:$k")];
        }
        $rows[] = [Kb::btn(\App\Bot\I18n::get('ui58'), 'pr:p')];
        $c->show(\App\Bot\I18n::get('ui314'), Kb::rows($rows));
    }

    private function pickTime(Ctx $c): void
    {
        $rows = [];
        foreach (\App\Bot\I18n::labels(Catalog::TIMES) as $m => $l) {
            $rows[] = [Kb::btn("⏱ $l", "pr:ts:$m")];
        }
        $rows[] = [Kb::btn(\App\Bot\I18n::get('ui58'), 'pr:p')];
        $c->show(\App\Bot\I18n::get('ui315'), Kb::rows($rows));
    }

    private function pickInterests(Ctx $c): void
    {
        $c->refreshUser();
        $sel = (array) json_dec($c->user['interests'], []);
        $rows = [];
        foreach (\App\Bot\I18n::labels(Catalog::INTERESTS) as $k => [$label]) {
            $rows[] = [Kb::btn((in_array($k, $sel, true) ? '✅ ' : '▫️ ') . $label, "pr:it:$k")];
        }
        $rows[] = [Kb::btn(\App\Bot\I18n::get('ui316'), 'pr:p')];
        $c->show(\App\Bot\I18n::get('ui317'), Kb::rows($rows));
    }

    private function toggleInterest(Ctx $c, string $key): void
    {
        if (isset(\App\Bot\I18n::labels(Catalog::INTERESTS)[$key])) {
            $c->refreshUser();
            $sel = (array) json_dec($c->user['interests'], []);
            $sel = in_array($key, $sel, true) ? array_values(array_diff($sel, [$key])) : [...$sel, $key];
            DB::update('users', ['interests' => json_enc($sel)], 'id = ?', [$c->uid()]);
        }
        $this->pickInterests($c);
    }

    private function dashboard(Ctx $c): void
    {
        $c->refreshUser();
        $u = $c->user;
        $uid = $c->uid();
        $prog = Gamify::progress((int) $u['xp']);

        $t = \App\Bot\I18n::get('ui318')
            . \App\Bot\I18n::get('ui181') . fa_num($prog['level']) . ' · ' . Gamify::title($prog['level']) . "\n"
            . bar($prog['pct']) . ' ' . fa_num($prog['into']) . '/' . fa_num($prog['need']) . \App\Bot\I18n::get('ui319')
            . \App\Bot\I18n::get('ui182') . fa_num(Gamify::liveStreak($u)) . \App\Bot\I18n::get('ui320') . fa_num((int) $u['streak_best']) . ")\n";

        // 7-day XP sparkline
        $days = [];
        foreach (DB::all('SELECT DATE(created_at) d, SUM(amount) s FROM xp_log WHERE user_id = ? AND created_at >= ? GROUP BY DATE(created_at)', [$uid, date('Y-m-d', strtotime('-6 days'))]) as $r) {
            $days[$r['d']] = (int) $r['s'];
        }
        $vals = [];
        for ($i = 6; $i >= 0; $i--) {
            $vals[] = $days[date('Y-m-d', strtotime("-$i days"))] ?? 0;
        }
        $t .= \App\Bot\I18n::get('ui321') . $this->spark($vals) . ' (' . fa_num(array_sum($vals)) . " XP)\n";

        $active = Learn::activePaths($uid);
        if ($active) {
            $t .= \App\Bot\I18n::get('ui322');
            foreach ($active as $ap) {
                $pr = Learn::progress($uid, (int) $ap['path_id']);
                $t .= "\n{$ap['icon']} " . Fmt::esc($ap['title']) . "\n   " . bar($pr['pct']) . ' ' . fa_num((int) round($pr['pct'])) . \App\Bot\I18n::get('ui206') . fa_num($pr['done']) . '/' . fa_num($pr['total']) . ')';
            }
        }

        $st = DB::row('SELECT COUNT(*) n, COALESCE(SUM(is_correct),0) ok FROM exercise_attempts WHERE user_id = ?', [$uid]);
        $lessons = (int) DB::val("SELECT COUNT(*) FROM user_lessons WHERE user_id = ? AND status = 'completed'", [$uid]);
        $t .= \App\Bot\I18n::get('ui323') . fa_num($lessons)
            . \App\Bot\I18n::get('ui324') . fa_num((int) $st['n']) . ($st['n'] > 0 ? ' (' . fa_num((int) round($st['ok'] / $st['n'] * 100)) . \App\Bot\I18n::get('ui325') : '');

        $weak = Mastery::weakest($uid, 3);
        if ($weak) {
            $t .= \App\Bot\I18n::get('ui326');
            foreach ($weak as $w) {
                $t .= "\n• " . Fmt::esc($w['title']) . \App\Bot\I18n::get('ui327') . fa_num($w['mastery']) . \App\Bot\I18n::get('ui214');
            }
        }
        $c->show($t, Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui300'), 'pr:p'), Kb::home()]]));
    }

    private function spark(array $vals): string
    {
        $bars = ['▁', '▂', '▃', '▄', '▅', '▆', '▇', '█'];
        $max = max($vals) ?: 1;
        return implode('', array_map(fn($v) => $v === 0 ? '▁' : $bars[min(7, (int) floor($v / $max * 7))], $vals));
    }
}
