<?php
declare(strict_types=1);

namespace App\Bot\Modules;

use App\Bot\Ctx;
use App\Bot\Kb;
use App\Bot\Kernel;
use App\Bot\Module;
use App\Core\Settings;
use App\Services\Fmt;
use App\Services\Gamify;
use App\Services\Learn;

/** Main menu + help. Other modules contribute buttons through menuRows(). */
final class MenuModule extends Module
{
    public static function prefix(): string
    {
        return 'm';
    }

    public function commands(): array
    {
        return ['career' => 'مسیر شغلی و مصاحبه', 'menu' => \App\Bot\I18n::get('ui178'), 'help' => \App\Bot\I18n::get('ui179')];
    }

    public function onCommand(Ctx $c, string $cmd, string $arg): bool
    {
        if ($cmd === 'career') {
            $c->reply('مسیر شغلی و مصاحبهٔ تمرینی', Kb::rows([[self::careerButton()], [Kb::home()]]));
            return true;
        }
        if ($cmd === 'menu') {
            $this->callback($c, 'home', []);
            return true;
        }
        if ($cmd === 'help') {
            $this->callback($c, 'help', []);
            return true;
        }
        return false;
    }

    public function callback(Ctx $c, string $action, array $args): void
    {
        match ($action) {
            'help' => $this->help($c),
            default => $this->home($c),
        };
    }

    private static function careerButton(): array
    {
        $base = rtrim((string) \App\Core\Config::get('base_url', ''), '/');
        return ['text' => '🚀 از صفر تا استخدام', 'web_app' => ['url' => $base . '/career/']];
    }

    public static function mainKeyboard(Ctx $c): array
    {
        $rows = [];
        if (str_starts_with((string) \App\Core\Config::get('base_url', ''), 'https://')) {
            $rows[] = [15, [self::careerButton()]];
        }
        foreach (Kernel::modules() as $m) {
            foreach ($m->menuRows($c) as $r) {
                $rows[] = $r;
            }
        }
        $rows[]=[95,[Kb::btn(\App\Bot\I18n::get('language_button'),'sh:language')]];
        usort($rows, fn($a, $b) => $a[0] <=> $b[0]);
        return Kb::rows(array_map(fn($r) => $r[1], $rows));
    }

    private function home(Ctx $c): void
    {
        $c->refreshUser();
        $u = $c->user;
        $c->clearState();
        $prog = Gamify::progress((int) $u['xp']);
        $name = Fmt::esc($u['display_name']);
        $academy = Fmt::esc((string) Settings::get('academy_name', \App\Bot\I18n::get('ui180')));

        $t = "🎓 <b>$academy</b>\n\n" . \App\Bot\I18n::get('ui546') . " $name 👋\n";
        $t .= \App\Bot\I18n::get('ui181') . fa_num($prog['level']) . ' · ' . Gamify::title($prog['level']) . ' · ' . fa_num((int) $u['xp']) . " XP\n";
        $streak = Gamify::liveStreak($u);
        $t .= \App\Bot\I18n::get('ui182') . ($streak > 0 ? fa_num($streak) . \App\Bot\I18n::get('ui183') : \App\Bot\I18n::get('ui184')) . "\n\n";

        $active = Learn::activePaths($c->uid());
        $next = null;
        foreach ($active as $ap) {
            $next = Learn::nextLesson($c->uid(), (int) $ap['path_id'], $ap['start_level']);
            if ($next) {
                $t .= \App\Bot\I18n::get('ui185') . Fmt::esc($next['title']) . '</b> (' . Fmt::esc($ap['title']) . ')';
                break;
            }
        }
        if (!$next) {
            $t .= $active ? \App\Bot\I18n::get('ui186') : \App\Bot\I18n::get('ui187');
        }

        $c->show($t, self::mainKeyboard($c));
    }

    private function help(Ctx $c): void
    {
        $t = \App\Bot\I18n::get('ui188')
            . \App\Bot\I18n::get('ui189')
            . \App\Bot\I18n::get('ui190')
            . \App\Bot\I18n::get('ui191')
            . \App\Bot\I18n::get('ui192')
            . \App\Bot\I18n::get('ui193')
            . \App\Bot\I18n::get('ui194');
        $c->show($t, Kb::rows([[Kb::home()]]));
    }

    public function menuRows(Ctx $c): array
    {
        return [[90, [Kb::btn(\App\Bot\I18n::get('ui195'), 'm:help')]]];
    }
}
