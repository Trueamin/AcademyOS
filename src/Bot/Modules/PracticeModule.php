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
use App\Services\Mastery;
use App\Services\Runner\Runner;

/**
 * 💻 Coding practice: code/debug exercises graded by running the learner's program against test
 * cases inside an EXTERNAL sandbox (Piston / Judge0, configured in the admin panel).
 * Without a runner nothing is "auto-passed": the UI says auto-grading is off and offers the AI review.
 */
final class PracticeModule extends Module
{
    private const PER_PAGE = 6;

    public static function prefix(): string
    {
        return 'pc';
    }

    public function states(): array
    {
        return ['code'];
    }

    public function commands(): array
    {
        return ['practice' => \App\Bot\I18n::get('ui253')];
    }

    public function onCommand(Ctx $c, string $cmd, string $arg): bool
    {
        if ($cmd !== 'practice') {
            return false;
        }
        $this->list($c, 1);
        return true;
    }

    public function menuRows(Ctx $c): array
    {
        return [[25, [Kb::btn(\App\Bot\I18n::get('ui254'), 'pc:l:1')]]];
    }

    public function callback(Ctx $c, string $action, array $args): void
    {
        $id = (int) ($args[0] ?? 0);
        if (in_array($action,['v','s','h'],true) && !\App\Services\Access::canOpenExercise($c->uid(),$id)) { $c->reply(\App\Bot\I18n::get('ui123'),Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui122'),'sh:home')]]));return; }
        match ($action) {
            'l' => $this->list($c, max(1, $id)),
            'v' => $this->view($c, $id),
            's' => $this->askCode($c, $id),
            'h' => $this->hint($c, $id),
            default => $this->list($c, 1),
        };
    }

    private function exercise(int $id): ?array
    {
        return DB::row(
            "SELECT e.*, c.title AS concept FROM exercises e LEFT JOIN concepts c ON c.id = e.concept_id
             WHERE e.id = ? AND e.type IN ('code','debug') AND e.status = 'published'",
            [$id]
        );
    }

    private function list(Ctx $c, int $page): void
    {
        $c->clearState();
        $total = (int) DB::val("SELECT COUNT(*) FROM exercises WHERE type IN ('code','debug') AND status = 'published'");
        if ($total === 0) {
            $c->show(\App\Bot\I18n::get('ui255'), Kb::rows([[Kb::home()]]));
            return;
        }
        $pages = (int) ceil($total / self::PER_PAGE);
        $page = min($page, $pages);
        $rows = DB::all(
            "SELECT e.id, e.type, e.language, e.difficulty, e.question,
                    (SELECT 1 FROM exercise_attempts a WHERE a.user_id = ? AND a.exercise_id = e.id AND a.is_correct = 1 LIMIT 1) AS solved
             FROM exercises e WHERE e.type IN ('code','debug') AND e.status = 'published'
             ORDER BY e.language, e.difficulty, e.id LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE),
            [$c->uid()]
        );
        $t = \App\Bot\I18n::get('ui256');
        $t .= Runner::isConfigured()
            ? \App\Bot\I18n::get('ui257')
            : \App\Bot\I18n::get('ui258');
        $kb = [];
        foreach ($rows as $r) {
            $label = ($r['solved'] ? '✅ ' : '▫️ ') . ($r['type'] === 'debug' ? '🐞 ' : '') . strtoupper((string) $r['language']) . ' · ' . str_cut(preg_replace('/\s+/u', ' ', $r['question']) ?? '', 34);
            $kb[] = [Kb::btn($label, 'pc:v:' . $r['id'])];
        }
        $kb[] = Kb::pager('pc:l', $page, $pages);
        $kb[] = [Kb::home()];
        $c->show($t, Kb::rows($kb));
    }

    private function view(Ctx $c, int $id): void
    {
        $ex = $this->exercise($id);
        if (!$ex) {
            $c->toast(\App\Bot\I18n::get('ui259'), true);
            return;
        }
        $c->clearState();
        $tests = (array) json_dec($ex['tests'], []);
        $samples = array_values(array_filter($tests, fn($t) => empty($t['hidden'])));
        $t = ($ex['type'] === 'debug' ? \App\Bot\I18n::get('ui260') : \App\Bot\I18n::get('ui261')) . ' · ' . Fmt::esc(Runner::LANGUAGES[$ex['language']] ?? (string) $ex['language'])
            . ' · ' . str_repeat('⭐', (int) $ex['difficulty']) . "\n\n" . Fmt::md($ex['question']);
        if (trim((string) $ex['starter_code']) !== '') {
            $t .= \App\Bot\I18n::get('ui262') . Fmt::code((string) $ex['starter_code'], (string) $ex['language']);
        }
        if ($samples) {
            $s = $samples[0];
            $t .= \App\Bot\I18n::get('ui263') . Fmt::esc(trim((string) ($s['input'] ?? '')) ?: \App\Bot\I18n::get('ui264')) . \App\Bot\I18n::get('ui265') . Fmt::esc((string) $s['expected']) . '</code>';
        }
        $solved = DB::val('SELECT 1 FROM exercise_attempts WHERE user_id = ? AND exercise_id = ? AND is_correct = 1 LIMIT 1', [$c->uid(), $id]);
        $kb = [[Kb::btn(($solved ? \App\Bot\I18n::get('ui266') : \App\Bot\I18n::get('ui267')) . \App\Bot\I18n::get('ui268'), "pc:s:$id")]];
        if (json_dec($ex['hints'], [])) {
            $kb[] = [Kb::btn(\App\Bot\I18n::get('ui57'), "pc:h:$id")];
        }
        if (AiService::enabled()) {
            $kb[] = [Kb::btn(\App\Bot\I18n::get('ui269'), "ai:ex:$id")];
        }
        $kb[] = [Kb::btn(\App\Bot\I18n::get('ui270'), 'pc:l:1'), Kb::home()];
        $c->show($t, Kb::rows($kb));
    }

    private function askCode(Ctx $c, int $id): void
    {
        $ex = $this->exercise($id);
        if (!$ex) {
            return;
        }
        $c->setState('code', ['ex' => $id, 'hints' => 0]);
        $c->show(
            \App\Bot\I18n::get('ui271') . "\n"
            . \App\Bot\I18n::get('ui272') . \App\Bot\I18n::get('ui273'),
            Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui58'), "pc:v:$id")]])
        );
    }

    private function hint(Ctx $c, int $id): void
    {
        $ex = $this->exercise($id);
        if (!$ex) {
            return;
        }
        $hints = (array) json_dec($ex['hints'], []);
        [$st, $d] = $c->state();
        $d = $st === 'code' && ($d['ex'] ?? 0) === $id ? $d : ['ex' => $id, 'hints' => 0];
        $n = min((int) $d['hints'] + 1, count($hints));
        if (!$hints) {
            $c->toast(\App\Bot\I18n::get('ui59'), true);
            return;
        }
        $d['hints'] = $n;
        $c->setState('code', $d);
        $c->toast();
        $c->reply(\App\Bot\I18n::get('ui60') . fa_num($n) . '/' . fa_num(count($hints)) . "</b>\n" . Fmt::md((string) $hints[$n - 1]) . \App\Bot\I18n::get('ui274'));
    }

    public function onText(Ctx $c, string $state, array $data): bool
    {
        if (!\App\Services\Access::canOpenExercise($c->uid(),(int)($data['ex']??0))) {$c->clearState();$c->reply(\App\Bot\I18n::get('ui123'));return true;}
        $ex = $this->exercise((int) ($data['ex'] ?? 0));
        if (!$ex) {
            $c->clearState();
            return false;
        }
        $code = Runner::cleanCode($c->text);
        if (mb_strlen($code) < 3) {
            $c->reply(\App\Bot\I18n::get('ui275'));
            return true;
        }
        if (mb_strlen($code) > Runner::MAX_CODE) {
            $c->reply(\App\Bot\I18n::get('ui276') . fa_num(Runner::MAX_CODE) . \App\Bot\I18n::get('ui277'));
            return true;
        }
        $back = Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui278'), 'pc:s:' . $ex['id']), Kb::btn(\App\Bot\I18n::get('ui279'), 'pc:v:' . $ex['id'])]]);

        if (!Runner::isConfigured()) {
            $this->fallbackReview($c, $ex, $code);
            return true;
        }
        if (!Security::rateLimit('run:' . $c->uid(), 8, 60)) {
            $c->reply(\App\Bot\I18n::get('ui280'));
            return true;
        }
        $tests = (array) json_dec($ex['tests'], []);
        if (!$tests) {
            $c->reply(\App\Bot\I18n::get('ui281'), $back);
            return true;
        }
        $c->tg->call('sendChatAction', ['chat_id' => $c->chatId, 'action' => 'typing']);
        $g = Runner::grade((string) $ex['language'], $code, $tests);

        if ($g['infra_error'] !== '') {
            \App\Core\Log::warning('Runner failure: ' . $g['infra_error'], ['exercise' => $ex['id']], 'runner');
            $c->reply(\App\Bot\I18n::get('ui282'), $back);
            return true;
        }

        $ok = $g['compile_error'] === '' && $g['total'] > 0 && $g['passed'] === $g['total'];
        $hints = (int) ($data['hints'] ?? 0);
        $first = $ok && !DB::val('SELECT 1 FROM exercise_attempts WHERE user_id = ? AND exercise_id = ? AND is_correct = 1 LIMIT 1', [$c->uid(), $ex['id']]);
        DB::insert('exercise_attempts', [
            'user_id' => $c->uid(), 'exercise_id' => $ex['id'], 'lesson_id' => $ex['lesson_id'], 'is_correct' => $ok ? 1 : 0,
            'answer' => mb_substr($code, 0, 8000), 'hints_used' => $hints,
        ]);
        Mastery::record($c->uid(), $ex['concept_id'] ? (int) $ex['concept_id'] : null, $ok, $hints);

        $t = $ok ? \App\Bot\I18n::get('ui283') : \App\Bot\I18n::get('ui284');
        if ($g['compile_error'] !== '') {
            $t = \App\Bot\I18n::get('ui285') . Fmt::code(str_cut($g['compile_error'], 700));
        } else {
            $t .= ' (' . fa_num($g['passed']) . '/' . fa_num($g['total']) . ")\n";
            foreach ($g['results'] as $r) {
                $t .= "\n" . ($r['pass'] ? '✅' : '❌') . \App\Bot\I18n::get('ui286') . fa_num($r['n']) . ($r['hidden'] ? \App\Bot\I18n::get('ui287') : '');
                if (!$r['pass']) {
                    if ($r['timed_out']) {
                        $t .= \App\Bot\I18n::get('ui288');
                    } elseif ($r['stderr'] !== '') {
                        $t .= "\n" . Fmt::code(str_cut($r['stderr'], 400));
                    } elseif (!$r['hidden']) {
                        $t .= \App\Bot\I18n::get('ui289') . Fmt::esc(trim($r['input']) ?: '—') . \App\Bot\I18n::get('ui290') . Fmt::esc(str_cut($r['expected'], 120)) . \App\Bot\I18n::get('ui291') . Fmt::esc(str_cut($r['got'], 120) ?: \App\Bot\I18n::get('ui292')) . '</code>';
                    }
                }
            }
        }
        $xp = 0;
        if ($first) {
            $xp = max(1, $hints > 0 ? (int) floor($ex['xp'] / 2) : (int) $ex['xp']);
            Gamify::award($c->uid(), $xp, 'exercise', 'exercise', (int) $ex['id']);
            Gamify::touchStreak($c->uid());
            $t .= "\n\n⭐ +" . fa_num($xp) . ' XP';
        }
        if ($ok && !empty($ex['explanation'])) {
            $t .= "\n\n🧠 " . Fmt::md($ex['explanation']);
        }
        if ($ok) {
            $c->clearState();
            $c->reply($t, Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui293'), 'pc:l:1'), Kb::home()]]));
            if ($first) {
                Events::record($c, $c->uid(), 'exercises_correct');
                Events::record($c, $c->uid(), 'code_passed');
            }
        } else {
            $c->reply($t . \App\Bot\I18n::get('ui294'), Kb::rows([
                [Kb::btn(\App\Bot\I18n::get('ui57'), 'pc:h:' . $ex['id'])],
                AiService::enabled() ? [Kb::btn(\App\Bot\I18n::get('ui83'), 'ai:ex:' . $ex['id'])] : [],
                [Kb::btn(\App\Bot\I18n::get('ui279'), 'pc:v:' . $ex['id'])],
            ]));
        }
        return true;
    }

    /** No sandbox configured: be honest, never mark as passed; optionally give an AI review. */
    private function fallbackReview(Ctx $c, array $ex, string $code): void
    {
        $kb = Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui279'), 'pc:v:' . $ex['id']), Kb::home()]]);
        if (!AiService::enabled()) {
            $c->reply(\App\Bot\I18n::get('ui295'), $kb);
            $c->clearState();
            return;
        }
        $c->tg->call('sendChatAction', ['chat_id' => $c->chatId, 'action' => 'typing']);
        $r = AiService::ask($c->user, 'review', 'exercise', (int) $ex['id'], "" . \App\Bot\I18n::get('ui547') . ":\n```\n$code\n```");
        $c->reply(
            $r['ok'] ? AiService::render($r['text']) . \App\Bot\I18n::get('ui296') : AiService::errorText($r['error'] ?? ''),
            $kb
        );
    }
}
