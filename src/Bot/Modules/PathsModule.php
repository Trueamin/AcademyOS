<?php
declare(strict_types=1);

namespace App\Bot\Modules;

use App\Bot\Ctx;
use App\Bot\Kb;
use App\Bot\Module;
use App\Core\DB;
use App\Services\Access;
use App\Services\Fmt;
use App\Services\Learn;

/** Path catalog, path details, chapters/lessons tree, enrolment and "continue learning". */
final class PathsModule extends Module
{
    private const PER_PAGE = 6;

    public static function prefix(): string
    {
        return 'pa';
    }

    public function commands(): array
    {
        return ['paths' => \App\Bot\I18n::get('ui196'), 'continue' => \App\Bot\I18n::get('ui197')];
    }

    public function onCommand(Ctx $c, string $cmd, string $arg): bool
    {
        if ($cmd === 'paths') {
            $this->listPaths($c, 1);
            return true;
        }
        if ($cmd === 'continue') {
            $this->continueLearning($c);
            return true;
        }
        return false;
    }

    public function menuRows(Ctx $c): array
    {
        $rows = [];
        if (Learn::activePaths($c->uid())) {
            $rows[] = [10, [Kb::btn(\App\Bot\I18n::get('ui198'), 'pa:cont')]];
        }
        $rows[] = [20, [Kb::btn(\App\Bot\I18n::get('ui199'), 'pa:list:1'), Kb::btn(\App\Bot\I18n::get('ui200'), 'pa:my')]];
        return $rows;
    }

    public function callback(Ctx $c, string $action, array $args): void
    {
        $id = (int) ($args[0] ?? 0);
        match ($action) {
            'list' => $this->listPaths($c, max(1, $id)),
            'my' => $this->myPaths($c),
            'v' => $this->view($c, $id),
            'go' => $this->enroll($c, $id),
            'ch' => $this->chapters($c, $id),
            'cl' => $this->chapterLessons($c, $id),
            'cont' => $this->continueLearning($c),
            default => null,
        };
    }

    private function listPaths(Ctx $c, int $page): void
    {
        $c->refreshUser();
        $rec = Learn::recommend($c->user);
        $all = Learn::publishedPaths();
        usort($all, fn($a, $b) => ($rec[$b['id']] ?? 0) <=> ($rec[$a['id']] ?? 0));
        $pages = max(1, (int) ceil(count($all) / self::PER_PAGE));
        $page = min($page, $pages);
        $slice = array_slice($all, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        $topIds = array_slice(array_keys($rec), 0, 3);
        $rows = [];
        foreach ($slice as $p) {
            $star = in_array((int) $p['id'], $topIds, true) ? '⭐ ' : '';
            $enrolled = Learn::userPath($c->uid(), (int) $p['id']) ? ' ✓' : '';
            $lock = (int) $p['is_free'] === 0 ? ' 💎' : '';
            $rows[] = [Kb::btn("$star{$p['icon']} {$p['title']}$lock$enrolled", 'pa:v:' . $p['id'])];
        }
        if ($pager = Kb::pager('pa:list', $page, $pages)) {
            $rows[] = $pager;
        }
        $rows[] = [Kb::home()];
        $t = \App\Bot\I18n::get('ui201');
        if (!$all) {
            $t = \App\Bot\I18n::get('ui202');
        }
        $c->show($t, Kb::rows($rows));
    }

    private function myPaths(Ctx $c): void
    {
        $active = Learn::activePaths($c->uid());
        if (!$active) {
            $c->show(\App\Bot\I18n::get('ui203'), Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui204'), 'pa:list:1')], [Kb::home()]]));
            return;
        }
        $t = \App\Bot\I18n::get('ui205');
        $rows = [];
        foreach ($active as $ap) {
            $pr = Learn::progress($c->uid(), (int) $ap['path_id']);
            $t .= "\n{$ap['icon']} <b>" . Fmt::esc($ap['title']) . "</b>\n" . bar($pr['pct']) . ' ' . fa_num((int) round($pr['pct'])) . \App\Bot\I18n::get('ui206') . fa_num($pr['done']) . '/' . fa_num($pr['total']) . ')';
            $rows[] = [Kb::btn("{$ap['icon']} {$ap['title']}", 'pa:v:' . $ap['path_id'])];
        }
        $rows[] = [Kb::home()];
        $c->show($t, Kb::rows($rows));
    }

    private function view(Ctx $c, int $id): void
    {
        $p = Learn::path($id);
        if (!$p) {
            $c->toast(\App\Bot\I18n::get('ui207'), true);
            return;
        }
        $lessons = Learn::lessonsOfPath($id);
        $chapters = count(array_unique(array_column($lessons, 'chapter_id')));
        $minutes = array_sum(array_column($lessons, 'est_minutes'));
        $up = Learn::userPath($c->uid(), $id);

        $t = "{$p['icon']} <b>" . Fmt::esc($p['title']) . "</b>\n<i>" . Fmt::esc($p['subtitle']) . "</i>\n\n"
            . Fmt::md((string) $p['description']) . "\n\n"
            . '📑 ' . fa_num($chapters) . \App\Bot\I18n::get('ui208') . fa_num(count($lessons)) . \App\Bot\I18n::get('ui209') . fa_num($minutes) . \App\Bot\I18n::get('ui210')
            . \App\Bot\I18n::get('ui211') . Fmt::levelLabel($p['level_from']) . ((int) $p['is_free'] === 0 ? \App\Bot\I18n::get('ui212') : '');

        $rows = [];
        if ($up) {
            $pr = Learn::progress($c->uid(), $id);
            $t .= \App\Bot\I18n::get('ui213') . bar($pr['pct']) . ' ' . fa_num((int) round($pr['pct'])) . \App\Bot\I18n::get('ui214');
            $next = Learn::nextLesson($c->uid(), $id, $up['start_level']);
            $rows[] = [$next ? Kb::btn(\App\Bot\I18n::get('ui215') . str_cut($next['title'], 28), 'ls:o:' . $next['id']) : Kb::btn(\App\Bot\I18n::get('ui173'), 'noop')];
        } else {
            $rows[] = [Kb::btn(\App\Bot\I18n::get('ui216'), 'pa:go:' . $id)];
        }
        if (!Access::canOpenPath($c->uid(), $p)) {
            $rows[] = [Kb::btn(\App\Bot\I18n::get('ui126'), 'sh:item:path:' . $id), Kb::btn(\App\Bot\I18n::get('ui127'), 'sh:list:plan:1')];
        }
        $rows[] = [Kb::btn(\App\Bot\I18n::get('ui217'), 'pa:ch:' . $id)];
        $rows[] = [Kb::btn(\App\Bot\I18n::get('ui218'), 'pa:list:1'), Kb::home()];
        $c->show($t, Kb::rows($rows));
    }

    private function enroll(Ctx $c, int $id): void
    {
        $p = Learn::path($id);
        if (!$p) {
            return;
        }
        if (!Access::canOpenPath($c->uid(), $p)) {
            $c->show("💎 <b>" . Fmt::esc($p['title']) . \App\Bot\I18n::get('ui219'), Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui126'), 'sh:item:path:' . $id), Kb::btn(\App\Bot\I18n::get('ui127'), 'sh:list:plan:1')], [Kb::btn(\App\Bot\I18n::get('ui58'), 'pa:v:' . $id)]]));
            return;
        }
        $c->refreshUser();
        $up = Learn::enroll($c->user, $id);
        $next = Learn::nextLesson($c->uid(), $id, $up['start_level']);
        $t = \App\Bot\I18n::get('ui220') . Fmt::esc($p['title']) . \App\Bot\I18n::get('ui221');
        if ($next) {
            $skipped = $next['chapter_level'] !== 'beginner' && $c->user['skill_level'] !== 'beginner';
            $t .= $skipped ? \App\Bot\I18n::get('ui222') . Fmt::levelLabel($c->user['skill_level']) . \App\Bot\I18n::get('ui223') : '';
            $t .= \App\Bot\I18n::get('ui224') . Fmt::esc($next['title']) . '</b>';
            $rows = [[Kb::btn(\App\Bot\I18n::get('ui225'), 'ls:o:' . $next['id'])]];
        } else {
            $t .= \App\Bot\I18n::get('ui226');
            $rows = [];
        }
        $rows[] = [Kb::btn(\App\Bot\I18n::get('ui227'), 'pa:v:' . $id), Kb::home()];
        $c->show($t, Kb::rows($rows));
    }

    private function chapters(Ctx $c, int $pathId): void
    {
        $p = Learn::path($pathId);
        if (!$p) {
            return;
        }
        $lessons = Learn::lessonsOfPath($pathId);
        $done = array_flip(Learn::completedIds($c->uid(), $pathId));
        $byChapter = [];
        foreach ($lessons as $l) {
            $byChapter[$l['chapter_id']]['t'] = $l['chapter_title'];
            $byChapter[$l['chapter_id']]['stage'] = $l['stage'];
            $byChapter[$l['chapter_id']]['n'] = ($byChapter[$l['chapter_id']]['n'] ?? 0) + 1;
            $byChapter[$l['chapter_id']]['d'] = ($byChapter[$l['chapter_id']]['d'] ?? 0) + (isset($done[$l['id']]) ? 1 : 0);
        }
        $t = \App\Bot\I18n::get('ui228') . Fmt::esc($p['title']) . "</b>\n";
        $rows = [];
        foreach ($byChapter as $cid => $ch) {
            $full = $ch['d'] === $ch['n'];
            $t .= "\n" . ($full ? '✅' : '▫️') . \App\Bot\I18n::get('ui229') . fa_num($ch['stage']) . ' · ' . Fmt::esc($ch['t']) . ' (' . fa_num($ch['d']) . '/' . fa_num($ch['n']) . ')';
            $rows[] = [Kb::btn(($full ? '✅ ' : '') . $ch['t'], 'pa:cl:' . $cid)];
        }
        $rows[] = [Kb::btn(\App\Bot\I18n::get('ui58'), 'pa:v:' . $pathId), Kb::home()];
        $c->show($t, Kb::rows($rows));
    }

    private function chapterLessons(Ctx $c, int $chapterId): void
    {
        $ch = DB::row("SELECT * FROM chapters WHERE id = ? AND status = 'published'", [$chapterId]);
        if (!$ch) {
            return;
        }
        $lessons = array_values(array_filter(Learn::lessonsOfPath((int) $ch['path_id']), fn($l) => (int) $l['chapter_id'] === $chapterId));
        $done = array_flip(Learn::completedIds($c->uid(), (int) $ch['path_id']));
        $t = '📖 <b>' . Fmt::esc($ch['title']) . "</b>\n" . Fmt::esc($ch['description']) . "\n";
        $rows = [];
        foreach ($lessons as $i => $l) {
            $mark = isset($done[$l['id']]) ? '✅' : '▫️';
            $rows[] = [Kb::btn("$mark " . fa_num($i + 1) . '. ' . $l['title'], 'ls:o:' . $l['id'])];
        }
        $rows[] = [Kb::btn(\App\Bot\I18n::get('ui230'), 'pa:ch:' . $ch['path_id']), Kb::home()];
        $c->show($t, Kb::rows($rows));
    }

    private function continueLearning(Ctx $c): void
    {
        foreach (Learn::activePaths($c->uid()) as $ap) {
            $next = Learn::nextLesson($c->uid(), (int) $ap['path_id'], $ap['start_level']);
            if ($next) {
                (new LessonModule())->open($c, (int) $next['id'], 1);
                return;
            }
        }
        $c->show(\App\Bot\I18n::get('ui231'), Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui232'), 'pa:list:1')], [Kb::home()]]));
    }
}
