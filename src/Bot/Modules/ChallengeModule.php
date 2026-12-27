<?php
declare(strict_types=1);

namespace App\Bot\Modules;

use App\Bot\Ctx;
use App\Bot\Kb;
use App\Bot\Module;
use App\Core\DB;
use App\Core\Security;
use App\Services\AiService;
use App\Services\Events;
use App\Services\Fmt;
use App\Services\Gamify;
use App\Services\Runner\Runner;

/**
 * 🏆 Challenges: daily / weekly / algorithm / logic / debug + timed contests.
 * Next-challenge selection is adaptive (±1 difficulty from the learner's recent success rate).
 * XP is paid only for the first correct solution; contest score = base XP + speed bonus (best per challenge).
 */
final class ChallengeModule extends Module
{
    private static function types(): array {return ['algorithm' => \App\Bot\I18n::get('ui23'), 'logic' => \App\Bot\I18n::get('ui24'), 'debug' => \App\Bot\I18n::get('ui25')];}
    private const GRACE = 15;
    private const PER_PAGE = 6;

    public static function prefix(): string
    {
        return 'ch';
    }

    public function states(): array
    {
        return ['chal'];
    }

    public function commands(): array
    {
        return ['challenge' => \App\Bot\I18n::get('ui26')];
    }

    public function onCommand(Ctx $c, string $cmd, string $arg): bool
    {
        if ($cmd !== 'challenge') {
            return false;
        }
        $this->home($c);
        return true;
    }

    public function menuRows(Ctx $c): array
    {
        return [[27, [Kb::btn(\App\Bot\I18n::get('ui27'), 'ch:home'), Kb::btn(\App\Bot\I18n::get('ui28'), 'gm:lb:all')]]];
    }

    public function callback(Ctx $c, string $action, array $args): void
    {
        $id = (int) ($args[0] ?? 0);
        match ($action) {
            'daily' => $this->featured($c, 'daily'),
            'weekly' => $this->featured($c, 'weekly'),
            'next' => $this->recommend($c),
            't' => $this->listType($c, (string) ($args[0] ?? ''), max(1, (int) ($args[1] ?? 1))),
            'v' => $this->view($c, $id),
            's' => $this->begin($c, $id),
            'a' => $this->answerChoice($c, $id, (int) ($args[1] ?? 0)),
            'h' => $this->hint($c, $id),
            'c' => $this->contests($c),
            'cv' => $this->contestView($c, $id),
            default => $this->home($c),
        };
    }

    /* ---------------- selection ---------------- */

    private function challenge(int $id): ?array
    {
        return DB::row("SELECT * FROM challenges WHERE id = ? AND status = 'published'", [$id]);
    }

    /** Is the challenge open right now (own window + its contest window)? Returns an error text or null. */
    private function closedReason(array $ch): ?string
    {
        $now = time();
        if ($ch['starts_at'] && strtotime($ch['starts_at']) > $now) {
            return \App\Bot\I18n::get('ui29') . jdate($ch['starts_at']) . ').';
        }
        if ($ch['ends_at'] && strtotime($ch['ends_at']) < $now) {
            return \App\Bot\I18n::get('ui30');
        }
        if ($ch['contest_id']) {
            $k = DB::row("SELECT * FROM contests WHERE id = ? AND status = 'published'", [$ch['contest_id']]);
            if (!$k) {
                return \App\Bot\I18n::get('ui31');
            }
            if (strtotime($k['starts_at']) > $now) {
                return \App\Bot\I18n::get('ui32') . jdate($k['starts_at']) . ').';
            }
            if (strtotime($k['ends_at']) < $now) {
                return \App\Bot\I18n::get('ui33');
            }
        }
        return null;
    }

    private function solved(int $uid, int $chId): bool
    {
        return (bool) DB::val('SELECT 1 FROM challenge_submissions WHERE user_id = ? AND challenge_id = ? AND is_correct = 1 LIMIT 1', [$uid, $chId]);
    }

    /** The rotating daily/weekly challenge: deterministic per day/week, among those currently open. */
    private function featuredChallenge(string $type): ?array
    {
        $list = DB::all(
            "SELECT * FROM challenges WHERE type = ? AND status = 'published' AND contest_id IS NULL
             AND (starts_at IS NULL OR starts_at <= NOW()) AND (ends_at IS NULL OR ends_at >= NOW()) ORDER BY id",
            [$type]
        );
        if (!$list) {
            return null;
        }
        $slot = $type === 'weekly' ? (int) date('W') + (int) date('o') * 53 : (int) date('z') + (int) date('Y') * 366;
        return $list[$slot % count($list)];
    }

    private function featured(Ctx $c, string $type): void
    {
        $ch = $this->featuredChallenge($type);
        if (!$ch) {
            $c->show(\App\Bot\I18n::get('ui34') . ($type === 'daily' ? \App\Bot\I18n::get('ui35') : \App\Bot\I18n::get('ui36')) . \App\Bot\I18n::get('ui37'), Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui38'), 'ch:home'), Kb::home()]]));
            return;
        }
        $this->view($c, (int) $ch['id']);
    }

    /** Adaptive pick: aim for the difficulty the learner's recent results suggest. */
    public static function targetDifficulty(int $uid): int
    {
        $recent = DB::all('SELECT s.is_correct, ch.difficulty FROM challenge_submissions s JOIN challenges ch ON ch.id = s.challenge_id WHERE s.user_id = ? ORDER BY s.id DESC LIMIT 10', [$uid]);
        $level = ['beginner' => 1, 'intermediate' => 2, 'advanced' => 3][(string) DB::val('SELECT skill_level FROM users WHERE id = ?', [$uid])] ?? 1;
        if (!$recent) {
            return $level;
        }
        $rate = array_sum(array_column($recent, 'is_correct')) / count($recent);
        $solvedDiff = array_map(fn($r) => (int) $r['difficulty'], array_filter($recent, fn($r) => (int) $r['is_correct'] === 1));
        $base = $solvedDiff ? (int) round(array_sum($solvedDiff) / count($solvedDiff)) : $level;
        return max(1, min(5, $base + ($rate >= 0.7 ? 1 : ($rate < 0.4 ? -1 : 0))));
    }

    private function recommend(Ctx $c): void
    {
        $uid = $c->uid();
        $target = self::targetDifficulty($uid);
        $ch = DB::row(
            "SELECT * FROM challenges ch WHERE status = 'published' AND contest_id IS NULL AND type IN ('algorithm','logic','debug')
             AND (ends_at IS NULL OR ends_at >= NOW()) AND (starts_at IS NULL OR starts_at <= NOW())
             AND NOT EXISTS (SELECT 1 FROM challenge_submissions s WHERE s.user_id = ? AND s.challenge_id = ch.id AND s.is_correct = 1)
             ORDER BY ABS(CAST(difficulty AS SIGNED) - ?) ASC, RAND() LIMIT 1",
            [$uid, $target]
        );
        if (!$ch) {
            $c->show(\App\Bot\I18n::get('ui39'), Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui38'), 'ch:home'), Kb::home()]]));
            return;
        }
        $this->view($c, (int) $ch['id'], \App\Bot\I18n::get('ui40') . fa_num($target) . ")</i>\n\n");
    }

    /* ---------------- screens ---------------- */

    private function home(Ctx $c): void
    {
        $c->clearState();
        $d = $this->featuredChallenge('daily');
        $w = $this->featuredChallenge('weekly');
        $uid = $c->uid();
        $solved = (int) DB::val('SELECT COUNT(DISTINCT challenge_id) FROM challenge_submissions WHERE user_id = ? AND is_correct = 1', [$uid]);
        $t = \App\Bot\I18n::get('ui41') . fa_num($solved) . '</b>';
        $kb = [];
        if ($d) {
            $kb[] = [Kb::btn(($this->solved($uid, (int) $d['id']) ? '✅' : '📅') . \App\Bot\I18n::get('ui42'), 'ch:daily')];
        }
        if ($w) {
            $kb[] = [Kb::btn(($this->solved($uid, (int) $w['id']) ? '✅' : '🗓') . \App\Bot\I18n::get('ui43'), 'ch:weekly')];
        }
        $kb[] = [Kb::btn(\App\Bot\I18n::get('ui44'), 'ch:next')];
        $row = [];
        foreach (self::types() as $k => $label) {
            $row[] = Kb::btn($label, "ch:t:$k:1");
        }
        $kb[] = $row;
        $kb[] = [Kb::btn(\App\Bot\I18n::get('ui45'), 'ch:c'), Kb::btn(\App\Bot\I18n::get('ui28'), 'gm:lb:all')];
        $kb[] = [Kb::home()];
        $c->show($t, Kb::rows($kb));
    }

    private function listType(Ctx $c, string $type, int $page): void
    {
        if (!isset(self::types()[$type])) {
            $this->home($c);
            return;
        }
        $total = (int) DB::val("SELECT COUNT(*) FROM challenges WHERE type = ? AND status = 'published' AND contest_id IS NULL", [$type]);
        if ($total === 0) {
            $c->show(\App\Bot\I18n::get('ui46'), Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui38'), 'ch:home')]]));
            return;
        }
        $pages = (int) ceil($total / self::PER_PAGE);
        $page = min($page, $pages);
        $rows = DB::all(
            "SELECT ch.id, ch.title, ch.difficulty, ch.xp, (SELECT 1 FROM challenge_submissions s WHERE s.user_id = ? AND s.challenge_id = ch.id AND s.is_correct = 1 LIMIT 1) AS solved
             FROM challenges ch WHERE type = ? AND status = 'published' AND contest_id IS NULL ORDER BY difficulty, id LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE),
            [$c->uid(), $type]
        );
        $kb = [];
        foreach ($rows as $r) {
            $kb[] = [Kb::btn(($r['solved'] ? '✅ ' : '▫️ ') . str_cut($r['title'], 28) . ' · ' . str_repeat('⭐', (int) $r['difficulty']), 'ch:v:' . $r['id'])];
        }
        $kb[] = Kb::pager("ch:t:$type", $page, $pages);
        $kb[] = [Kb::btn(\App\Bot\I18n::get('ui38'), 'ch:home'), Kb::home()];
        $c->show(self::types()[$type] . \App\Bot\I18n::get('ui47'), Kb::rows($kb));
    }

    private function view(Ctx $c, int $id, string $prefix = ''): void
    {
        $ch = $this->challenge($id);
        if (!$ch) {
            $c->toast(\App\Bot\I18n::get('ui48'), true);
            return;
        }
        $c->clearState();
        $typeLabel = ['daily' => \App\Bot\I18n::get('ui49'), 'weekly' => \App\Bot\I18n::get('ui50'), 'contest' => \App\Bot\I18n::get('ui51')] + self::types();
        $t = $prefix . '<b>' . Fmt::esc($ch['title']) . "</b>\n" . ($typeLabel[$ch['type']] ?? '') . ' · ' . str_repeat('⭐', (int) $ch['difficulty']) . ' · ' . fa_num((int) $ch['xp']) . ' XP';
        if ((int) $ch['time_limit_sec'] > 0) {
            $t .= ' · ⏱ ' . fa_num((int) ceil($ch['time_limit_sec'] / 60)) . \App\Bot\I18n::get('ui52');
        }
        $t .= "\n\n" . Fmt::md($ch['question']);
        if (trim((string) $ch['starter_code']) !== '') {
            $t .= "\n\n" . Fmt::code((string) $ch['starter_code'], (string) $ch['language']);
        }
        $kb = [];
        if ($closed = $this->closedReason($ch)) {
            $t .= "\n\n" . $closed;
        } elseif ($this->solved($c->uid(), $id)) {
            $t .= \App\Bot\I18n::get('ui53');
            $kb[] = [Kb::btn(\App\Bot\I18n::get('ui54'), "ch:s:$id")];
        } else {
            $kb[] = [Kb::btn((int) $ch['time_limit_sec'] > 0 ? \App\Bot\I18n::get('ui55') : \App\Bot\I18n::get('ui56'), "ch:s:$id")];
        }
        if (json_dec($ch['hints'], []) && !$this->solved($c->uid(), $id)) {
            $kb[] = [Kb::btn(\App\Bot\I18n::get('ui57'), "ch:h:$id")];
        }
        $back = $ch['contest_id'] ? 'ch:cv:' . $ch['contest_id'] : 'ch:home';
        $kb[] = [Kb::btn(\App\Bot\I18n::get('ui58'), $back), Kb::home()];
        $c->show($t, Kb::rows($kb));
    }

    private function hint(Ctx $c, int $id): void
    {
        $ch = $this->challenge($id);
        $hints = $ch ? (array) json_dec($ch['hints'], []) : [];
        if (!$hints) {
            $c->toast(\App\Bot\I18n::get('ui59'), true);
            return;
        }
        [$st, $d] = $c->state();
        $d = $st === 'chal' && ($d['id'] ?? 0) === $id ? $d : ['id' => $id, 't0' => 0, 'hints' => 0];
        $n = min((int) $d['hints'] + 1, count($hints));
        $d['hints'] = $n;
        if ($st === 'chal') {
            $c->setState('chal', $d);
        }
        $c->toast();
        $c->reply(\App\Bot\I18n::get('ui60') . fa_num($n) . '/' . fa_num(count($hints)) . "</b>\n" . Fmt::md((string) $hints[$n - 1]));
    }

    private function begin(Ctx $c, int $id): void
    {
        $ch = $this->challenge($id);
        if (!$ch) {
            return;
        }
        if ($closed = $this->closedReason($ch)) {
            $c->toast(strip_tags($closed), true);
            return;
        }
        if ($ch['answer_type'] === 'code' && !Runner::isConfigured()) {
            $c->show(\App\Bot\I18n::get('ui61'), Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui58'), "ch:v:$id")]]));
            return;
        }
        $c->setState('chal', ['id' => $id, 't0' => time(), 'hints' => 0]);
        $kb = [];
        if ($ch['answer_type'] === 'mcq') {
            foreach ((array) json_dec($ch['options'], []) as $i => $o) {
                $kb[] = [Kb::btn(fa_num($i + 1) . '. ' . str_cut((string) $o, 50), "ch:a:$id:" . ($i + 1))];
            }
            $msg = \App\Bot\I18n::get('ui62');
        } elseif ($ch['answer_type'] === 'code') {
            $msg = \App\Bot\I18n::get('ui63');
        } else {
            $msg = \App\Bot\I18n::get('ui64');
        }
        $kb[] = [Kb::btn(\App\Bot\I18n::get('ui65'), "ch:v:$id")];
        $c->show('⏱ <b>' . Fmt::esc($ch['title']) . "</b>\n\n" . Fmt::md($ch['question']) . "\n\n$msg", Kb::rows($kb));
    }

    private function answerChoice(Ctx $c, int $id, int $choice): void
    {
        [$st, $d] = $c->state();
        $ch = $this->challenge($id);
        if ($st !== 'chal' || ($d['id'] ?? 0) !== $id || !$ch || $ch['answer_type'] !== 'mcq') {
            $c->toast(\App\Bot\I18n::get('ui66'));
            return;
        }
        $this->finish($c, $ch, $d, $choice === (int) $ch['answer'], (string) $choice);
    }

    public function onText(Ctx $c, string $state, array $d): bool
    {
        $ch = $this->challenge((int) ($d['id'] ?? 0));
        if (!$ch || $ch['answer_type'] === 'mcq') {
            return false;
        }
        if (!Security::rateLimit('chal:' . $c->uid(), 12, 60)) {
            $c->reply(\App\Bot\I18n::get('ui67'));
            return true;
        }
        if ($ch['answer_type'] === 'code') {
            $code = Runner::cleanCode($c->text);
            if (mb_strlen($code) < 3 || mb_strlen($code) > Runner::MAX_CODE) {
                $c->reply(\App\Bot\I18n::get('ui68') . fa_num(Runner::MAX_CODE) . \App\Bot\I18n::get('ui69'));
                return true;
            }
            $g = Runner::grade((string) $ch['language'], $code, (array) json_dec($ch['tests'], []));
            if ($g['infra_error'] !== '') {
                \App\Core\Log::warning('Runner failure (challenge): ' . $g['infra_error'], [], 'runner');
                $c->reply(\App\Bot\I18n::get('ui70'));
                return true;
            }
            $ok = $g['compile_error'] === '' && $g['total'] > 0 && $g['passed'] === $g['total'];
            $extra = $g['compile_error'] !== '' ? "\n" . Fmt::code(str_cut($g['compile_error'], 500)) : \App\Bot\I18n::get('ui71') . fa_num($g['passed']) . '/' . fa_num($g['total']);
            $this->finish($c, $ch, $d, $ok, mb_substr($code, 0, 8000), $extra);
            return true;
        }
        $given = $this->norm($c->text);
        $ok = false;
        foreach (preg_split('/\R/u', (string) $ch['answer']) ?: [] as $a) {
            if ($given !== '' && $given === $this->norm($a)) {
                $ok = true;
            }
        }
        $this->finish($c, $ch, $d, $ok, mb_substr($c->text, 0, 2000));
        return true;
    }

    private function norm(string $s): string
    {
        $s = en_num(mb_strtolower(trim($s)));
        $s = strtr($s, ['ي' => 'ی', 'ك' => 'ک', "\u{200c}" => ' ']);
        return trim(preg_replace('/\s+/u', ' ', $s) ?? '');
    }

    private function finish(Ctx $c, array $ch, array $d, bool $ok, string $given, string $extra = ''): void
    {
        $uid = $c->uid();
        $id = (int) $ch['id'];
        $elapsed = max(0, time() - (int) ($d['t0'] ?? time()));
        $limit = (int) $ch['time_limit_sec'];
        $late = $limit > 0 && $elapsed > $limit + self::GRACE;
        // re-check the window at submit time (a contest may have ended while the learner was typing)
        if ($this->closedReason($ch) !== null) {
            $c->clearState();
            $c->reply(\App\Bot\I18n::get('ui76'), Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui38'), 'ch:home')]]));
            return;
        }
        $already = $this->solved($uid, $id);
        $score = 0;
        $bonus = 0;
        if ($ok && !$late) {
            $bonus = $limit > 0 && $elapsed < $limit ? (int) floor($ch['xp'] * 0.5 * (1 - $elapsed / $limit)) : 0;
            $score = (int) $ch['xp'] + $bonus;
        }
        $good = $ok && !$late;
        DB::insert('challenge_submissions', ['user_id' => $uid, 'challenge_id' => $id, 'answer' => $given, 'is_correct' => $good ? 1 : 0, 'score' => $score, 'time_taken_sec' => $elapsed]);

        if ($late && $ok) {
            $c->clearState();
            $c->reply(\App\Bot\I18n::get('ui77') . fa_num($elapsed) . \App\Bot\I18n::get('ui78') . fa_num($limit) . \App\Bot\I18n::get('ui79') . $extra, Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui80'), "ch:v:$id"), Kb::btn(\App\Bot\I18n::get('ui38'), 'ch:home')]]));
            return;
        }
        if (!$good) {
            $c->reply(\App\Bot\I18n::get('ui81') . $extra . \App\Bot\I18n::get('ui82'), Kb::rows([
                [Kb::btn(\App\Bot\I18n::get('ui57'), "ch:h:$id")],
                AiService::enabled() ? [Kb::btn(\App\Bot\I18n::get('ui83'), "ai:ch:$id")] : [],
                [Kb::btn(\App\Bot\I18n::get('ui65'), "ch:v:$id")],
            ]));
            if ($ch['answer_type'] === 'mcq') {
                $c->clearState();
            }
            return;
        }
        $c->clearState();
        $t = \App\Bot\I18n::get('ui84');
        if (!$already) {
            $xp = (int) $ch['xp'] + $bonus;
            Gamify::award($uid, $xp, 'challenge', 'challenge', $id);
            Gamify::touchStreak($uid);
            $t .= "\n⭐ +" . fa_num($xp) . ' XP' . ($bonus ? \App\Bot\I18n::get('ui85') . fa_num($bonus) . \App\Bot\I18n::get('ui86') : '');
        } else {
            $t .= \App\Bot\I18n::get('ui87');
        }
        $c->reply($t . $extra, Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui88'), 'ch:next'), Kb::btn(\App\Bot\I18n::get('ui38'), 'ch:home')]]));
        if (!$already) {
            Events::record($c, $uid, 'challenges_solved');
        }
    }

    /* ---------------- contests ---------------- */

    private function contests(Ctx $c): void
    {
        $rows = DB::all("SELECT * FROM contests WHERE status = 'published' AND ends_at > NOW() - INTERVAL 3 DAY ORDER BY starts_at DESC LIMIT 8");
        if (!$rows) {
            $c->show(\App\Bot\I18n::get('ui89'), Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui38'), 'ch:home'), Kb::home()]]));
            return;
        }
        $kb = [];
        foreach ($rows as $r) {
            $state = strtotime($r['starts_at']) > time() ? '⏳' : (strtotime($r['ends_at']) < time() ? '🏁' : '🔥');
            $kb[] = [Kb::btn("$state " . str_cut($r['title'], 40), 'ch:cv:' . $r['id'])];
        }
        $kb[] = [Kb::btn(\App\Bot\I18n::get('ui38'), 'ch:home'), Kb::home()];
        $c->show(\App\Bot\I18n::get('ui90'), Kb::rows($kb));
    }

    private function contestView(Ctx $c, int $id): void
    {
        $k = DB::row("SELECT * FROM contests WHERE id = ? AND status = 'published'", [$id]);
        if (!$k) {
            $c->toast(\App\Bot\I18n::get('ui91'), true);
            return;
        }
        $now = time();
        $state = strtotime($k['starts_at']) > $now ? \App\Bot\I18n::get('ui92') . jdate($k['starts_at']) : (strtotime($k['ends_at']) < $now ? \App\Bot\I18n::get('ui93') : \App\Bot\I18n::get('ui94') . jdate($k['ends_at']));
        $t = '⏱ <b>' . Fmt::esc($k['title']) . "</b>\n$state\n" . ($k['description'] ? "\n" . Fmt::md($k['description']) . "\n" : '');

        $top = DB::all(
            "SELECT u.display_name, SUM(b.best) AS pts FROM (
                SELECT s.user_id, s.challenge_id, MAX(s.score) AS best FROM challenge_submissions s
                JOIN challenges ch ON ch.id = s.challenge_id WHERE ch.contest_id = ? AND s.is_correct = 1 GROUP BY s.user_id, s.challenge_id
             ) b JOIN users u ON u.id = b.user_id GROUP BY b.user_id ORDER BY pts DESC LIMIT 10",
            [$id]
        );
        if ($top) {
            $t .= \App\Bot\I18n::get('ui95');
            foreach ($top as $i => $r) {
                $t .= fa_num($i + 1) . '. ' . Fmt::esc(str_cut($r['display_name'], 20)) . ' — ' . fa_num((int) $r['pts']) . "\n";
            }
        }
        $kb = [];
        foreach (DB::all("SELECT id, title FROM challenges WHERE contest_id = ? AND status = 'published' ORDER BY difficulty, id", [$id]) as $ch) {
            $kb[] = [Kb::btn(($this->solved($c->uid(), (int) $ch['id']) ? '✅ ' : '▫️ ') . str_cut($ch['title'], 40), 'ch:v:' . $ch['id'])];
        }
        $kb[] = [Kb::btn(\App\Bot\I18n::get('ui96'), 'ch:c'), Kb::home()];
        $c->show($t, Kb::rows($kb));
    }
}
