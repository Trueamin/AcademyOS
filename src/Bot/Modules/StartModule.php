<?php
declare(strict_types=1);

namespace App\Bot\Modules;

use App\Bot\Ctx;
use App\Bot\Kb;
use App\Bot\Module;
use App\Core\DB;
use App\Core\Settings;
use App\Services\Catalog;
use App\Services\Fmt;
use App\Services\Learn;

/**
 * Onboarding wizard:  goal → interests → daily time → self-level → placement test → recommendations.
 * The wizard is fully inline-button driven and resumable at any step.
 */
final class StartModule extends Module
{
    public static function prefix(): string
    {
        return 's';
    }

    public function commands(): array
    {
        return ['start' => \App\Bot\I18n::get('ui401')];
    }

    public function onCommand(Ctx $c, string $cmd, string $arg): bool
    {
        if ($cmd !== 'start') {
            return false;
        }
        $this->captureReferral($c, $arg);
        if ($c->user['onboarding_step'] === 'done') {
            (new MenuModule())->callback($c, 'home', []);
        } elseif ($c->user['onboarding_step'] === 'new') {
            $this->welcome($c);
        } else {
            $this->resume($c);
        }
        return true;
    }

    /** /start ref_CODE — remember who invited this (still brand-new) user. The reward comes later, on a real learning event. */
    private function captureReferral(Ctx $c, string $arg): void
    {
        if (!preg_match('/^ref_([A-Z0-9]{6,12})$/', $arg, $m) || $c->user['onboarding_step'] !== 'new' || !empty($c->user['referred_by'])) {
            return;
        }
        $inviter = (int) \App\Core\DB::val('SELECT id FROM users WHERE referral_code = ?', [$m[1]]);
        if ($inviter > 0 && $inviter !== $c->uid()) {
            \App\Core\DB::update('users', ['referred_by' => $inviter], 'id = ? AND referred_by IS NULL', [$c->uid()]);
            $c->user['referred_by'] = $inviter;
        }
    }

    public function callback(Ctx $c, string $action, array $args): void
    {
        switch ($action) {
            case 'resume':
                $c->user['onboarding_step'] === 'new' ? $this->welcome($c) : $this->resume($c);
                break;
            case 'go':
                $this->setStep($c, 'goal');
                $this->askGoal($c);
                break;
            case 'goal':
                if (isset(\App\Bot\I18n::labels(Catalog::GOALS)[$args[0] ?? ''])) {
                    DB::update('users', ['goal' => $args[0]], 'id = ?', [$c->uid()]);
                    $this->setStep($c, 'interests');
                    $c->refreshUser();
                    $this->askInterests($c);
                }
                break;
            case 'int':
                $this->toggleInterest($c, (string) ($args[0] ?? ''));
                break;
            case 'intd':
                $c->refreshUser();
                if (!json_dec($c->user['interests'], [])) {
                    $c->toast(\App\Bot\I18n::get('ui402'), true);
                    break;
                }
                $this->setStep($c, 'time');
                $this->askTime($c);
                break;
            case 'time':
                $m = (int) ($args[0] ?? 30);
                if (isset(\App\Bot\I18n::labels(Catalog::TIMES)[$m])) {
                    DB::update('users', ['daily_minutes' => $m], 'id = ?', [$c->uid()]);
                    $this->setStep($c, 'level');
                    $this->askLevel($c);
                }
                break;
            case 'lvl':
                $l = (string) ($args[0] ?? '');
                if (isset(\App\Bot\I18n::labels(Catalog::SELF_LEVELS)[$l])) {
                    DB::update('users', ['self_level' => $l, 'skill_level' => Catalog::selfToLevel($l)], 'id = ?', [$c->uid()]);
                    $this->setStep($c, 'placement');
                    $c->refreshUser();
                    $this->offerPlacement($c);
                }
                break;
            case 'skipp':
                $this->finish($c, false);
                break;
        }
    }

    private function setStep(Ctx $c, string $step): void
    {
        DB::update('users', ['onboarding_step' => $step], 'id = ?', [$c->uid()]);
        $c->user['onboarding_step'] = $step;
    }

    public function resume(Ctx $c): void
    {
        $c->refreshUser();
        match ($c->user['onboarding_step']) {
            'goal' => $this->askGoal($c),
            'interests' => $this->askInterests($c),
            'time' => $this->askTime($c),
            'level' => $this->askLevel($c),
            'placement' => $this->offerPlacement($c),
            default => $this->welcome($c),
        };
    }

    private function welcome(Ctx $c): void
    {
        $custom = trim((string) Settings::get('welcome_text', ''));
        $academy = Fmt::esc((string) Settings::get('academy_name', \App\Bot\I18n::get('ui180')));
        $t = $custom !== '' ? Fmt::md($custom) : \App\Bot\I18n::get('ui549',$academy) . "\n\n"
            . \App\Bot\I18n::get('ui403')
            . \App\Bot\I18n::get('ui404');
        $c->show($t, Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui405'), 's:go')]]));
    }

    private function askGoal(Ctx $c): void
    {
        $rows = [];
        foreach (\App\Bot\I18n::labels(Catalog::GOALS) as $k => $label) {
            $rows[] = [Kb::btn($label, "s:goal:$k")];
        }
        $c->show(\App\Bot\I18n::get('ui406'), Kb::rows($rows));
    }

    private function askInterests(Ctx $c): void
    {
        $c->refreshUser();
        $sel = (array) json_dec($c->user['interests'], []);
        $rows = [];
        foreach (\App\Bot\I18n::labels(Catalog::INTERESTS) as $k => [$label]) {
            $rows[] = [Kb::btn((in_array($k, $sel, true) ? '✅ ' : '▫️ ') . $label, "s:int:$k")];
        }
        $rows[] = [Kb::btn(\App\Bot\I18n::get('ui407'), 's:intd')];
        $c->show(\App\Bot\I18n::get('ui408'), Kb::rows($rows));
    }

    private function toggleInterest(Ctx $c, string $key): void
    {
        if (!isset(\App\Bot\I18n::labels(Catalog::INTERESTS)[$key])) {
            return;
        }
        $c->refreshUser();
        $sel = (array) json_dec($c->user['interests'], []);
        $sel = in_array($key, $sel, true) ? array_values(array_diff($sel, [$key])) : [...$sel, $key];
        DB::update('users', ['interests' => json_enc($sel)], 'id = ?', [$c->uid()]);
        $this->askInterests($c);
    }

    private function askTime(Ctx $c): void
    {
        $rows = [];
        foreach (\App\Bot\I18n::labels(Catalog::TIMES) as $m => $label) {
            $rows[] = [Kb::btn("⏱ $label", "s:time:$m")];
        }
        $c->show(\App\Bot\I18n::get('ui409'), Kb::rows($rows));
    }

    private function askLevel(Ctx $c): void
    {
        $rows = [];
        foreach (\App\Bot\I18n::labels(Catalog::SELF_LEVELS) as $k => $label) {
            $rows[] = [Kb::btn($label, "s:lvl:$k")];
        }
        $c->show(\App\Bot\I18n::get('ui410'), Kb::rows($rows));
    }

    private function offerPlacement(Ctx $c): void
    {
        $n = (int) DB::val("SELECT COUNT(*) FROM placement_questions WHERE status = 'published'");
        if ($n < 3) {
            $this->finish($c, false);
            return;
        }
        $c->show(
            \App\Bot\I18n::get('ui411')
            . \App\Bot\I18n::get('ui412')
            . \App\Bot\I18n::get('ui413'),
            Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui414'), 'pl:start')], [Kb::btn(\App\Bot\I18n::get('ui415'), 's:skipp')]])
        );
    }

    /** Called when onboarding ends (after the placement test or when it is skipped). */
    public function finish(Ctx $c, bool $afterPlacement): void
    {
        $this->setStep($c, 'done');
        $c->clearState();
        $c->refreshUser();
        $u = $c->user;

        $t = $afterPlacement ? '' : \App\Bot\I18n::get('ui416') . Fmt::levelLabel($u['skill_level']) . "</b>\n\n";
        $t .= \App\Bot\I18n::get('ui417');
        $rec = array_slice(Learn::recommend($u), 0, 3, true);
        $rows = [];
        foreach ($rec as $pid => $score) {
            $p = Learn::path($pid);
            if (!$p) {
                continue;
            }
            $t .= "\n{$p['icon']} <b>" . Fmt::esc($p['title']) . '</b> — ' . Fmt::esc($p['subtitle']);
            $rows[] = [Kb::btn("{$p['icon']} {$p['title']}", "pa:v:$pid")];
        }
        if (!$rec) {
            $t .= \App\Bot\I18n::get('ui418');
        }
        $rows[] = [Kb::btn(\App\Bot\I18n::get('ui419'), 'pa:list:1'), Kb::home()];
        $c->show($t, Kb::rows($rows));
    }
}
