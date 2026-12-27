<?php
declare(strict_types=1);

namespace App\Bot\Modules;

use App\Bot\Ctx;
use App\Bot\Kb;
use App\Bot\Module;
use App\Core\DB;
use App\Services\Fmt;
use App\Services\Gamify;

/**
 * Adaptive placement test.  Starts at a difficulty chosen from the learner's self-assessment,
 * goes harder after a correct answer and easier after a wrong one, and weights points by difficulty.
 */
final class PlacementModule extends Module
{
    private const TOTAL = 10;

    private static function topics(): array {return [
        'basics' => \App\Bot\I18n::get('ui233'), 'logic' => \App\Bot\I18n::get('ui234'), 'python' => 'Python', 'web' => \App\Bot\I18n::get('ui235'),
        'js' => 'JavaScript', 'php' => 'PHP', 'sql' => \App\Bot\I18n::get('ui236'), 'tools' => \App\Bot\I18n::get('ui237'), 'general' => \App\Bot\I18n::get('ui238'),
    ];}

    public static function prefix(): string
    {
        return 'pl';
    }

    public function callback(Ctx $c, string $action, array $args): void
    {
        match ($action) {
            'start' => $this->begin($c),
            'a' => $this->answer($c, (int) ($args[0] ?? 0), (int) ($args[1] ?? 0)),
            'rec' => (new StartModule())->finish($c, true),
            default => null,
        };
    }

    private function begin(Ctx $c): void
    {
        $c->refreshUser();
        $count = (int) DB::val("SELECT COUNT(*) FROM placement_questions WHERE status = 'published'");
        if ($count < 3) {
            $c->show(\App\Bot\I18n::get('ui239'), Kb::rows([[Kb::home()]]));
            return;
        }
        $diff = ['none' => 1, 'some' => 2, 'experienced' => 3][$c->user['self_level'] ?? 'none'] ?? 1;
        $data = ['asked' => [], 'n' => 0, 'total' => min(self::TOTAL, $count), 'diff' => $diff, 'current' => 0, 'hist' => []];
        $this->ask($c, $data);
    }

    private function pick(array $data): ?array
    {
        $in = implode(',', array_map('intval', $data['asked'] ?: [0]));
        $order = [$data['diff'], $data['diff'] - 1, $data['diff'] + 1, $data['diff'] - 2, $data['diff'] + 2];
        foreach ($order as $d) {
            if ($d < 1 || $d > 3) {
                continue;
            }
            $q = DB::row("SELECT * FROM placement_questions WHERE status='published' AND difficulty = ? AND id NOT IN ($in) ORDER BY RAND() LIMIT 1", [$d]);
            if ($q) {
                return $q;
            }
        }
        return null;
    }

    private function ask(Ctx $c, array $data): void
    {
        if ($data['n'] >= $data['total'] || !($q = $this->pick($data))) {
            $this->finishTest($c, $data);
            return;
        }
        $data['current'] = (int) $q['id'];
        $data['asked'][] = (int) $q['id'];
        $c->setState('placement', $data);

        $opts = (array) json_dec($q['options'], []);
        $text = \App\Bot\I18n::get('ui240') . fa_num($data['n'] + 1) . \App\Bot\I18n::get('ui78') . fa_num($data['total']) . "</b>\n"
            . bar(($data['n']) / $data['total'] * 100) . "\n\n" . Fmt::md($q['question']) . "\n";
        $rows = [];
        foreach ($opts as $i => $o) {
            $text .= "\n" . fa_num($i + 1) . '. ' . Fmt::md((string) $o);
        }
        $nums = [];
        foreach (array_keys($opts) as $i) {
            $nums[] = Kb::btn(fa_num($i + 1), 'pl:a:' . $q['id'] . ':' . ($i + 1));
        }
        $rows[] = $nums;
        $rows[] = [Kb::btn(\App\Bot\I18n::get('ui145'), 'pl:a:' . $q['id'] . ':0')];
        $c->show($text, Kb::rows($rows));
    }

    private function answer(Ctx $c, int $qid, int $choice): void
    {
        [$state, $data] = $c->state();
        if ($state !== 'placement' || (int) ($data['current'] ?? 0) !== $qid) {
            $c->toast(\App\Bot\I18n::get('ui147'));
            return;
        }
        $q = DB::row('SELECT * FROM placement_questions WHERE id = ?', [$qid]);
        if (!$q) {
            return;
        }
        $ok = $choice > 0 && $choice === (int) $q['answer'];
        $data['hist'][] = ['id' => $qid, 'ok' => $ok, 'd' => (int) $q['difficulty'], 'topic' => $q['topic'], 'pick' => $choice];
        $data['n']++;
        $data['diff'] = $ok ? min(3, (int) $q['difficulty'] + 1) : max(1, (int) $q['difficulty'] - 1);
        $data['current'] = 0;
        $c->toast($ok ? \App\Bot\I18n::get('ui140') : ($choice === 0 ? \App\Bot\I18n::get('ui241') : \App\Bot\I18n::get('ui141')));
        $this->ask($c, $data);
    }

    private function finishTest(Ctx $c, array $data): void
    {
        $hist = $data['hist'];
        $pts = 0;
        $max = 0;
        $correct = 0;
        $topics = [];
        foreach ($hist as $h) {
            $max += $h['d'];
            $topics[$h['topic']][1] = ($topics[$h['topic']][1] ?? 0) + $h['d'];
            $topics[$h['topic']][0] = ($topics[$h['topic']][0] ?? 0) + ($h['ok'] ? $h['d'] : 0);
            if ($h['ok']) {
                $pts += $h['d'];
                $correct++;
            }
        }
        $pct = $max > 0 ? (int) round($pts / $max * 100) : 0;
        $level = $pct < 35 ? 'beginner' : ($pct < 70 ? 'intermediate' : 'advanced');

        $c->refreshUser();
        $first = (int) $c->user['placement_done'] === 0;
        DB::update('users', [
            'skill_level' => $level, 'placement_score' => $pct, 'placement_done' => 1, 'onboarding_step' => 'done',
        ], 'id = ?', [$c->uid()]);

        $strong = [];
        $weak = [];
        foreach ($topics as $topic => [$p, $m]) {
            $ratio = $m > 0 ? $p / $m : 0;
            $label = self::topics()[$topic] ?? $topic;
            DB::upsert('user_skills', [
                'user_id' => $c->uid(), 'skill' => $label, 'level' => max(1, (int) ceil($ratio * 5)), 'source' => 'placement',
            ], ['level', 'source']);
            $ratio >= 0.7 ? $strong[] = $label : ($ratio < 0.5 ? $weak[] = $label : null);
        }
        if ($first) {
            Gamify::award($c->uid(), 30, 'placement', 'placement', null);
        }
        $c->clearState();

        $t = \App\Bot\I18n::get('ui242')
            . \App\Bot\I18n::get('ui243') . Fmt::levelLabel($level) . "</b>\n"
            . \App\Bot\I18n::get('ui244') . fa_num($pct) . \App\Bot\I18n::get('ui164') . bar($pct) . "\n"
            . \App\Bot\I18n::get('ui245') . fa_num($correct) . \App\Bot\I18n::get('ui78') . fa_num(count($hist)) . "\n";
        if ($strong) {
            $t .= \App\Bot\I18n::get('ui246') . implode('، ', array_map([Fmt::class, 'esc'], $strong));
        }
        if ($weak) {
            $t .= \App\Bot\I18n::get('ui247') . implode('، ', array_map([Fmt::class, 'esc'], $weak));
        }
        $wrong = array_values(array_filter($hist, fn($h) => !$h['ok']));
        $shown = 0;
        foreach ($wrong as $h) {
            $q = DB::row('SELECT question, options, answer, explanation FROM placement_questions WHERE id = ?', [$h['id']]);
            if ($q && $q['explanation'] && $shown < 3) {
                if ($shown === 0) {
                    $t .= \App\Bot\I18n::get('ui248');
                }
                $opts = (array) json_dec($q['options'], []);
                $t .= "\n\n• " . Fmt::md(str_cut($q['question'], 140)) . \App\Bot\I18n::get('ui249') . Fmt::md((string) ($opts[(int) $q['answer'] - 1] ?? '')) . "\n  " . Fmt::md((string) $q['explanation']);
                $shown++;
            }
        }
        if ($first) {
            $t .= \App\Bot\I18n::get('ui250');
        }
        $t .= \App\Bot\I18n::get('ui251');
        $c->show($t, Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui252'), 'pl:rec')]]));
    }
}
