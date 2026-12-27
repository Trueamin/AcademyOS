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

/**
 * 🤖 AI Coding Mentor.  Entry points: main menu, /ask, and "ask the mentor" buttons that other
 * modules attach to lessons, exercises, challenges and projects (callback ai:ex:ID, ai:ls:ID, …).
 * The conversation is a sticky state ('ai') so the learner can keep chatting; /cancel leaves it.
 */
final class AiModule extends Module
{
    private static function modes(): array {return [
        'ask' => [\App\Bot\I18n::get('ui1'), \App\Bot\I18n::get('ui2')],
        'explain' => [\App\Bot\I18n::get('ui3'), \App\Bot\I18n::get('ui4')],
        'review' => [\App\Bot\I18n::get('ui5'), \App\Bot\I18n::get('ui6')],
    ];}

    public static function prefix(): string
    {
        return 'ai';
    }

    public function states(): array
    {
        return ['ai'];
    }

    public function commands(): array
    {
        return ['ask' => \App\Bot\I18n::get('ui7')];
    }

    public function onCommand(Ctx $c, string $cmd, string $arg): bool
    {
        if ($cmd !== 'ask') {
            return false;
        }
        $arg === '' ? $this->home($c) : $this->start($c, 'ask', 'free', null, $arg);
        return true;
    }

    public function menuRows(Ctx $c): array
    {
        return [[40, [Kb::btn(\App\Bot\I18n::get('ui8'), 'ai:home')]]];
    }

    public function callback(Ctx $c, string $action, array $args): void
    {
        $id = (int) ($args[0] ?? 0);
        switch ($action) {
            case 'home': $this->home($c); break;
            case 'm': isset(self::modes()[$args[0] ?? '']) ? $this->start($c, $args[0], 'free', null) : $this->home($c); break;
            case 'ex': $this->contextStart($c, 'exercise', $id, 'hint'); break;
            case 'ls': $this->contextStart($c, 'lesson', $id, 'ask'); break;
            case 'ch': $this->contextStart($c, 'challenge', $id, 'hint'); break;
            case 'pj': $this->contextStart($c, 'project', $id, 'ask'); break;
            case 'end': $c->clearState(); $this->home($c); break;
        }
    }

    private function home(Ctx $c): void
    {
        $c->clearState();
        if (!AiService::enabled()) {
            $c->show(AiService::errorText('disabled'), Kb::rows([[Kb::home()]]));
            return;
        }
        $left = AiService::remaining($c->uid());
        $t = \App\Bot\I18n::get('ui9')
            . \App\Bot\I18n::get('ui10') . fa_num($left) . \App\Bot\I18n::get('ui11') . fa_num(AiService::dailyLimit($c->uid()));
        $rows = [];
        foreach (self::modes() as $k => [$label]) {
            $rows[] = [Kb::btn($label, "ai:m:$k")];
        }
        $rows[] = [Kb::home()];
        $c->show($t, Kb::rows($rows));
    }

    /** Open a conversation tied to a lesson/exercise/challenge/project. */
    private function contextStart(Ctx $c, string $type, int $id, string $mode): void
    {
        $table = ['exercise' => 'exercises', 'lesson' => 'lessons', 'challenge' => 'challenges', 'project' => 'projects'][$type];
        if (!$id || !DB::val("SELECT 1 FROM `$table` WHERE id = ?", [$id])) {
            $c->toast(\App\Bot\I18n::get('ui12'), true);
            return;
        }
        if (!AiService::enabled()) {
            $c->show(AiService::errorText('disabled'), Kb::rows([[Kb::home()]]));
            return;
        }
        $this->start($c, $mode, $type, $id);
    }

    private function start(Ctx $c, string $mode, string $ctxType, ?int $ctxId, ?string $first = null): void
    {
        if (!AiService::enabled()) {
            $c->reply(AiService::errorText('disabled'), Kb::rows([[Kb::home()]]));
            return;
        }
        $c->setState('ai', ['mode' => $mode, 'ctx' => $ctxType, 'id' => $ctxId]);
        if ($first !== null) {
            $this->handle($c, ['mode' => $mode, 'ctx' => $ctxType, 'id' => $ctxId], $first);
            return;
        }
        $hint = $ctxType === 'free'
            ? self::modes()[$mode][1]
            : \App\Bot\I18n::get('ui13');
        $c->show("🤖 <b>" . \App\Bot\I18n::get('ui543') . "</b>\n\n$hint\n\n<i>" . \App\Bot\I18n::get('ui544') . "</i>", Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui14'), 'ai:end')]]));
    }

    public function onText(Ctx $c, string $state, array $data): bool
    {
        return $this->handle($c, $data, $c->text);
    }

    private function handle(Ctx $c, array $data, string $text): bool
    {
        $mode = (string) ($data['mode'] ?? 'ask');
        $ctx = (string) ($data['ctx'] ?? 'free');
        $id = isset($data['id']) ? (int) $data['id'] : null;

        if (mb_strlen($text) < 2) {
            $c->reply(\App\Bot\I18n::get('ui15'));
            return true;
        }
        if (!Security::rateLimit('ai:' . $c->uid(), 6, 60)) {
            $c->reply(\App\Bot\I18n::get('ui16'));
            return true;
        }
        $c->tg->call('sendChatAction', ['chat_id' => $c->chatId, 'action' => 'typing']);
        $r = AiService::ask($c->user, $mode, $ctx, $id, $text);
        $back = match ($ctx) {
            'exercise' => [Kb::btn(\App\Bot\I18n::get('ui17'), 'pc:v:' . (int) $id)],
            'challenge' => [Kb::btn(\App\Bot\I18n::get('ui18'), 'ch:v:' . (int) $id)],
            'project' => [Kb::btn(\App\Bot\I18n::get('ui19'), 'pj:v:' . (int) $id)],
            'lesson' => [Kb::btn(\App\Bot\I18n::get('ui20'), 'ls:o:' . (int) $id)],
            default => [],
        };
        $end = Kb::rows([$back, [Kb::btn(\App\Bot\I18n::get('ui14'), 'ai:end')]]);
        if (!$r['ok']) {
            $c->reply(AiService::errorText($r['error'] ?? ''), $end);
            return true;
        }
        $left = AiService::remaining($c->uid());
        $c->reply(AiService::render($r['text']) . \App\Bot\I18n::get('ui21') . fa_num($left) . \App\Bot\I18n::get('ui22'), $end);
        Events::record($c, $c->uid(), 'ai_questions');
        return true;
    }
}
