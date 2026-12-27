<?php
declare(strict_types=1);

namespace App\Bot\Modules;

use App\Bot\Ctx;
use App\Bot\Kb;
use App\Bot\Module;
use App\Core\DB;
use App\Services\Events;
use App\Services\Fmt;
use App\Services\Gamify;
use App\Services\Mastery;

/**
 * 🔁 Spaced-repetition review (SM-2 data lives in user_concepts, written by Mastery::record).
 * A session = one question per due concept, sized from the learner's daily minutes.
 */
final class ReviewModule extends Module
{
    private const DAILY_XP_CAP = 20; // review XP per day, so reviews can't be farmed
    private const REVIEW_XP = 2;

    public static function prefix(): string
    {
        return 'rv';
    }

    public function states(): array
    {
        return ['review'];
    }

    public function commands(): array
    {
        return ['review' => \App\Bot\I18n::get('ui378')];
    }

    public function onCommand(Ctx $c, string $cmd, string $arg): bool
    {
        if ($cmd !== 'review') {
            return false;
        }
        $this->home($c);
        return true;
    }

    public function menuRows(Ctx $c): array
    {
        $due = self::dueCount($c->uid());
        return [[26, [Kb::btn(\App\Bot\I18n::get('ui379') . ($due > 0 ? ' (' . fa_num($due) . ')' : ''), 'rv:home')]]];
    }

    public function callback(Ctx $c, string $action, array $args): void
    {
        match ($action) {
            'go' => $this->start($c),
            'a' => $this->answerChoice($c, (int) ($args[0] ?? 0), (int) ($args[1] ?? 0)),
            'n' => $this->next($c),
            default => $this->home($c),
        };
    }

    public static function dueCount(int $uid): int
    {
        return (int) DB::val(
            'SELECT COUNT(*) FROM user_concepts uc WHERE uc.user_id = ? AND uc.due_at <= NOW()
             AND EXISTS (SELECT 1 FROM exercises e WHERE e.concept_id = uc.concept_id AND e.status = \'published\' AND e.type IN (\'mcq\',\'tf\',\'short\'))',
            [$uid]
        );
    }

    public static function sessionSize(array $user): int
    {
        return max(3, min(10, (int) round(((int) $user['daily_minutes']) / 3)));
    }

    private function home(Ctx $c): void
    {
        $c->clearState();
        $uid = $c->uid();
        $due = self::dueCount($uid);
        $t = \App\Bot\I18n::get('ui380');
        $t .= \App\Bot\I18n::get('ui381') . fa_num($due) . "</b>\n";

        // forgetting detector: overdue by more than a week, or mastery fell low
        $fading = DB::all(
            "SELECT c.title, uc.mastery, DATEDIFF(NOW(), uc.due_at) AS late FROM user_concepts uc JOIN concepts c ON c.id = uc.concept_id
             WHERE uc.user_id = ? AND ((uc.due_at < NOW() - INTERVAL 7 DAY) OR (uc.mastery < 40 AND uc.wrong_count > 0)) ORDER BY uc.mastery ASC LIMIT 4",
            [$uid]
        );
        if ($fading) {
            $t .= \App\Bot\I18n::get('ui382');
            foreach ($fading as $f) {
                $t .= '• ' . Fmt::esc($f['title']) . \App\Bot\I18n::get('ui327') . fa_num((int) $f['mastery']) . \App\Bot\I18n::get('ui214') . ((int) $f['late'] > 7 ? ' · ' . fa_num((int) $f['late']) . \App\Bot\I18n::get('ui383') : '') . "\n";
            }
        }
        $weak = Mastery::weakest($uid, 3);
        if ($weak && !$fading) {
            $t .= \App\Bot\I18n::get('ui384') . implode('، ', array_map(fn($w) => Fmt::esc($w['title']), $weak)) . "\n";
        }
        $kb = [];
        if ($due > 0) {
            $n = min($due, self::sessionSize($c->user));
            $kb[] = [Kb::btn(\App\Bot\I18n::get('ui385') . fa_num($n) . \App\Bot\I18n::get('ui134'), 'rv:go')];
        } else {
            $next = DB::val('SELECT MIN(due_at) FROM user_concepts WHERE user_id = ? AND due_at > NOW()', [$uid]);
            $t .= $next ? \App\Bot\I18n::get('ui386') . time_until((string) $next) . '.' : \App\Bot\I18n::get('ui387');
        }
        $kb[] = [Kb::home()];
        $c->show($t, Kb::rows($kb));
    }

    private function start(Ctx $c): void
    {
        $uid = $c->uid();
        $concepts = DB::all(
            "SELECT uc.concept_id FROM user_concepts uc WHERE uc.user_id = ? AND uc.due_at <= NOW()
             AND EXISTS (SELECT 1 FROM exercises e WHERE e.concept_id = uc.concept_id AND e.status = 'published' AND e.type IN ('mcq','tf','short'))
             ORDER BY uc.mastery ASC, uc.due_at ASC LIMIT " . self::sessionSize($c->user),
            [$uid]
        );
        $queue = [];
        foreach ($concepts as $r) {
            // prefer an exercise the learner has already seen (it measures retention), else any
            $ex = DB::val(
                "SELECT e.id FROM exercises e WHERE e.concept_id = ? AND e.status = 'published' AND e.type IN ('mcq','tf','short')
                 ORDER BY (SELECT COUNT(*) FROM exercise_attempts a WHERE a.user_id = ? AND a.exercise_id = e.id) DESC, RAND() LIMIT 1",
                [$r['concept_id'], $uid]
            );
            if ($ex && \App\Services\Access::canOpenExercise($uid,(int)$ex)) {
                $queue[] = (int) $ex;
            }
        }
        if (!$queue) {
            $this->home($c);
            return;
        }
        $c->setState('review', ['queue' => $queue, 'i' => 0, 'ok' => 0, 'fb' => false, 'xp' => 0]);
        $this->show($c, ['queue' => $queue, 'i' => 0, 'ok' => 0, 'fb' => false, 'xp' => 0]);
    }

    private function show(Ctx $c, array $d): void
    {
        $ex = DB::row('SELECT * FROM exercises WHERE id = ?', [$d['queue'][$d['i']]]);
        if (!$ex||!\App\Services\Access::canOpenExercise($c->uid(),(int)$ex['id'])) {$c->clearState();$c->reply(\App\Bot\I18n::get('ui388'));return;}
        $head = \App\Bot\I18n::get('ui389') . fa_num($d['i'] + 1) . \App\Bot\I18n::get('ui78') . fa_num(count($d['queue'])) . "</b>\n\n" . Fmt::md($ex['question']) . "\n";
        if ($ex['type'] === 'short') {
            $c->show($head . \App\Bot\I18n::get('ui390'), Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui391'), 'rv:home')]]));
            return;
        }
        $labels = $ex['type'] === 'tf' ? [\App\Bot\I18n::get('ui140'), \App\Bot\I18n::get('ui141')] : array_map(fn($o) => str_cut((string) $o, 50), (array) json_dec($ex['options'], []));
        $kb = [];
        foreach ($labels as $i => $l) {
            $kb[] = [Kb::btn(fa_num($i + 1) . '. ' . $l, 'rv:a:' . $ex['id'] . ':' . ($i + 1))];
        }
        $kb[] = [Kb::btn(\App\Bot\I18n::get('ui391'), 'rv:home')];
        $c->show($head, Kb::rows($kb));
    }

    private function answerChoice(Ctx $c, int $exId, int $choice): void
    {
        [$st, $d] = $c->state();
        if ($st !== 'review' || ($d['queue'][$d['i']] ?? 0) !== $exId || !empty($d['fb'])) {
            $c->toast(\App\Bot\I18n::get('ui147'));
            return;
        }
        $ex = DB::row('SELECT * FROM exercises WHERE id = ?', [$exId]);
        if (!$ex || !\App\Services\Access::canOpenExercise($c->uid(),(int)$exId)) {
            return;
        }
        $ok = match ($ex['type']) {
            'mcq' => $choice === (int) $ex['answer'],
            'tf' => in_array($choice,[1,2],true) && ($choice === 1) === (strtolower(trim((string) $ex['answer'])) === 'true'),
            default => false,
        };
        $this->grade($c, $d, $ex, $ok, (string) $choice);
    }

    public function onText(Ctx $c, string $state, array $d): bool
    {
        $ex = DB::row('SELECT * FROM exercises WHERE id = ?', [$d['queue'][$d['i']] ?? 0]);
        if (!$ex || !\App\Services\Access::canOpenExercise($c->uid(),(int)$ex['id']) || $ex['type'] !== 'short' || !empty($d['fb'])) {
            return false;
        }
        $given = $this->norm($c->text);
        $ok = false;
        foreach (preg_split('/\R/u', (string) $ex['answer']) ?: [] as $a) {
            if ($given !== '' && $given === $this->norm($a)) {
                $ok = true;
            }
        }
        $this->grade($c, $d, $ex, $ok, $c->text);
        return true;
    }

    private function norm(string $s): string
    {
        $s = en_num(mb_strtolower(trim($s)));
        $s = strtr($s, ['ي' => 'ی', 'ك' => 'ک', "\u{200c}" => ' ']);
        return trim(preg_replace('/\s+/u', ' ', $s) ?? '');
    }

    private function grade(Ctx $c, array $d, array $ex, bool $ok, string $given): void
    {
        $uid = $c->uid();
        DB::insert('exercise_attempts', ['user_id' => $uid, 'exercise_id' => $ex['id'], 'lesson_id' => $ex['lesson_id'], 'is_correct' => $ok ? 1 : 0, 'answer' => mb_substr($given, 0, 500)]);
        Mastery::record($uid, $ex['concept_id'] ? (int) $ex['concept_id'] : null, $ok);

        $xp = 0;
        if ($ok) {
            $today = (int) DB::val("SELECT COALESCE(SUM(amount),0) FROM xp_log WHERE user_id = ? AND reason = 'review' AND created_at >= CURDATE()", [$uid]);
            if ($today < self::DAILY_XP_CAP) {
                $xp = self::REVIEW_XP;
                Gamify::award($uid, $xp, 'review', 'exercise', (int) $ex['id']);
            }
            $d['ok']++;
        }
        $d['xp'] += $xp;
        $d['fb'] = true;
        $c->setState('review', $d);
        Gamify::touchStreak($uid);

        $t = $ok ? \App\Bot\I18n::get('ui392') . ($xp ? " +$xp XP" : '') : \App\Bot\I18n::get('ui393');
        if (!$ok) {
            $t .= \App\Bot\I18n::get('ui153') . $this->correct($ex);
        }
        if (!empty($ex['explanation'])) {
            $t .= "\n\n🧠 " . Fmt::md($ex['explanation']);
        }
        $last = $d['i'] >= count($d['queue']) - 1;
        $c->show($t, Kb::rows([[Kb::btn($last ? \App\Bot\I18n::get('ui154') : \App\Bot\I18n::get('ui155'), 'rv:n')]]));
        Events::record($c, $uid, 'reviews_done');
    }

    private function correct(array $ex): string
    {
        if ($ex['type'] === 'mcq') {
            $o = (array) json_dec($ex['options'], []);
            return fa_num((int) $ex['answer']) . '. ' . Fmt::md((string) ($o[(int) $ex['answer'] - 1] ?? ''));
        }
        if ($ex['type'] === 'tf') {
            return strtolower(trim((string) $ex['answer'])) === 'true' ? \App\Bot\I18n::get('ui156') : \App\Bot\I18n::get('ui157');
        }
        return '<code>' . Fmt::esc(preg_split('/\R/u', (string) $ex['answer'])[0] ?? '') . '</code>';
    }

    private function next(Ctx $c): void
    {
        [$st, $d] = $c->state();
        if ($st !== 'review' || empty($d['fb'])) {
            $this->home($c);
            return;
        }
        $d['i']++;
        $d['fb'] = false;
        if ($d['i'] >= count($d['queue'])) {
            $c->clearState();
            $n = count($d['queue']);
            $c->show(
                \App\Bot\I18n::get('ui394') . fa_num($d['ok']) . \App\Bot\I18n::get('ui78') . fa_num($n) . ($d['xp'] ? "\n⭐ +" . fa_num($d['xp']) . ' XP' : '')
                . "\n\n" . ($d['ok'] === $n ? \App\Bot\I18n::get('ui395') : \App\Bot\I18n::get('ui396')),
                Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui379'), 'rv:home'), Kb::home()]])
            );
            return;
        }
        $c->setState('review', $d);
        $this->show($c, $d);
    }
}
