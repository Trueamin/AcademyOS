<?php
declare(strict_types=1);

namespace App\Bot\Modules;

use App\Bot\Ctx;
use App\Bot\Kb;
use App\Bot\Module;
use App\Core\DB;
use App\Core\Security;
use App\Services\AiService;
use App\Services\Fmt;

/**
 * 🛠 Project-based learning: real projects with steps, evidence submission (GitHub link / file / code)
 * and review (AI feedback for text/code + human review in the admin panel).  Completing a project is
 * decided by a reviewer — never by the learner pressing a button.
 */
final class ProjectModule extends Module
{
    private const FILE_EXT = ['zip', 'py', 'js', 'php', 'html', 'css', 'txt', 'md', 'pdf', 'sql', 'json', 'c', 'cpp', 'java', 'sh'];
    private const MAX_FILE = 5 * 1024 * 1024;
    private const PER_PAGE = 6;
    private const STATUS = ['in_progress' => '🔨', 'submitted' => '📤', 'needs_changes' => '🛠', 'completed' => '✅'];

    public static function prefix(): string
    {
        return 'pj';
    }

    public function states(): array
    {
        return ['pjs'];
    }

    public function commands(): array
    {
        return ['projects' => \App\Bot\I18n::get('ui328')];
    }

    public function onCommand(Ctx $c, string $cmd, string $arg): bool
    {
        if ($cmd !== 'projects') {
            return false;
        }
        $this->list($c, 1);
        return true;
    }

    public function menuRows(Ctx $c): array
    {
        return [[24, [Kb::btn(\App\Bot\I18n::get('ui329'), 'pj:l:1'), Kb::btn(\App\Bot\I18n::get('ui330'), 'pj:port')]]];
    }

    public function callback(Ctx $c, string $action, array $args): void
    {
        $id = (int) ($args[0] ?? 0);
        $n = (int) ($args[1] ?? 1);
        match ($action) {
            'l' => $this->list($c, max(1, $id)),
            'v' => $this->view($c, $id),
            'go' => $this->startProject($c, $id),
            'st' => $this->step($c, $id, $n),
            'dn' => $this->stepDone($c, $id, $n),
            'sub' => $this->submitMenu($c, $id),
            'k' => $this->askSubmission($c, $id, (string) ($args[1] ?? '')),
            'port' => $this->portfolio($c),
            default => $this->list($c, 1),
        };
    }

    private function project(int $id): ?array
    {
        return DB::row("SELECT p.*, pa.title AS path_title FROM projects p LEFT JOIN paths pa ON pa.id = p.path_id WHERE p.id = ? AND p.status = 'published'", [$id]);
    }

    private function mine(int $uid, int $pid): ?array
    {
        return DB::row('SELECT * FROM user_projects WHERE user_id = ? AND project_id = ?', [$uid, $pid]);
    }

    private function list(Ctx $c, int $page): void
    {
        $c->clearState();
        $total = (int) DB::val("SELECT COUNT(*) FROM projects WHERE status = 'published'");
        if ($total === 0) {
            $c->show(\App\Bot\I18n::get('ui331'), Kb::rows([[Kb::home()]]));
            return;
        }
        $pages = (int) ceil($total / self::PER_PAGE);
        $page = min($page, $pages);
        $rows = DB::all(
            "SELECT p.id, p.title, p.difficulty, p.min_level, up.status AS mine FROM projects p LEFT JOIN user_projects up ON up.project_id = p.id AND up.user_id = ?
             WHERE p.status = 'published' ORDER BY p.sort, p.difficulty, p.id LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE),
            [$c->uid()]
        );
        $kb = [];
        foreach ($rows as $r) {
            $kb[] = [Kb::btn((self::STATUS[$r['mine']] ?? '▫️') . ' ' . str_cut($r['title'], 30) . ' · ' . str_repeat('⭐', (int) $r['difficulty']), 'pj:v:' . $r['id'])];
        }
        $kb[] = Kb::pager('pj:l', $page, $pages);
        $kb[] = [Kb::btn(\App\Bot\I18n::get('ui330'), 'pj:port'), Kb::home()];
        $c->show(\App\Bot\I18n::get('ui332'), Kb::rows($kb));
    }

    private function view(Ctx $c, int $id): void
    {
        $p = \App\Services\Access::canOpenProject($c->uid(),$id)?$this->project($id):null;
        if (!$p) {
            $c->toast(\App\Bot\I18n::get('ui333'), true);
            return;
        }
        $c->clearState();
        $mine = $this->mine($c->uid(), $id);
        $steps = (int) DB::val('SELECT COUNT(*) FROM project_steps WHERE project_id = ?', [$id]);
        $t = '🛠 <b>' . Fmt::esc($p['title']) . "</b>\n" . Fmt::levelLabel($p['min_level']) . ' · ' . str_repeat('⭐', (int) $p['difficulty']) . ' · ' . fa_num((int) $p['xp_reward']) . " XP\n\n" . Fmt::md((string) $p['description']);
        foreach (['skills_required' => \App\Bot\I18n::get('ui334'), 'criteria' => \App\Bot\I18n::get('ui335')] as $f => $label) {
            $lines = array_filter(array_map('trim', preg_split('/\R/u', (string) $p[$f]) ?: []));
            if ($lines) {
                $t .= "\n\n<b>$label:</b>\n" . implode("\n", array_map(fn($l) => '• ' . Fmt::esc($l), $lines));
            }
        }
        if ($p['expected_output']) {
            $t .= \App\Bot\I18n::get('ui336') . Fmt::md($p['expected_output']);
        }
        $kb = [];
        if (!$mine) {
            $kb[] = [Kb::btn(\App\Bot\I18n::get('ui337') . fa_num($steps) . \App\Bot\I18n::get('ui338'), "pj:go:$id")];
        } else {
            $t .= "\n\n" . self::STATUS[$mine['status']] . \App\Bot\I18n::get('ui339') . ['in_progress' => \App\Bot\I18n::get('ui340') . fa_num(min($steps, (int) $mine['current_step'])) . \App\Bot\I18n::get('ui78') . fa_num($steps) . ')', 'submitted' => \App\Bot\I18n::get('ui341'), 'needs_changes' => \App\Bot\I18n::get('ui342'), 'completed' => \App\Bot\I18n::get('ui343')][$mine['status']];
            if ($mine['status'] !== 'completed') {
                $kb[] = [Kb::btn(\App\Bot\I18n::get('ui344'), "pj:st:$id:" . max(1, min($steps, (int) $mine['current_step'])))];
                if ((int) $mine['current_step'] > $steps && $mine['status'] !== 'submitted') {
                    $kb[] = [Kb::btn(\App\Bot\I18n::get('ui345'), "pj:sub:$id")];
                }
            }
            $last = DB::row('SELECT * FROM project_submissions WHERE user_project_id = ? ORDER BY id DESC LIMIT 1', [$mine['id']]);
            if ($last && $last['status'] === 'reviewed') {
                $t .= \App\Bot\I18n::get('ui346') . fa_num((int) $last['score']) . '): ' . Fmt::esc((string) $last['reviewer_note']);
            }
        }
        if (AiService::enabled()) {
            $kb[] = [Kb::btn(\App\Bot\I18n::get('ui269'), "ai:pj:$id")];
        }
        $kb[] = [Kb::btn(\App\Bot\I18n::get('ui347'), 'pj:l:1'), Kb::home()];
        $c->show(str_cut($t, 3900), Kb::rows($kb));
    }

    private function startProject(Ctx $c, int $id): void
    {
        $p = \App\Services\Access::canOpenProject($c->uid(),$id)?$this->project($id):null;
        if (!$p) {
            return;
        }
        DB::exec("INSERT IGNORE INTO user_projects (user_id, project_id, status, current_step) VALUES (?, ?, 'in_progress', 1)", [$c->uid(), $id]);
        $this->step($c, $id, 1);
    }

    private function step(Ctx $c, int $id, int $n): void
    {
        $mine = $this->mine($c->uid(), $id);
        $steps = DB::all('SELECT * FROM project_steps WHERE project_id = ? ORDER BY sort, id', [$id]);
        if (!$mine || !$steps) {
            $this->view($c, $id);
            return;
        }
        $n = max(1, min($n, count($steps)));
        $s = $steps[$n - 1];
        $done = (int) $mine['current_step'] > $n;
        $t = \App\Bot\I18n::get('ui348') . fa_num($n) . \App\Bot\I18n::get('ui78') . fa_num(count($steps)) . ': ' . Fmt::esc($s['title']) . "</b>\n\n" . Fmt::md((string) $s['body']);
        $kb = [];
        if (!$done && (int) $mine['current_step'] === $n) {
            $kb[] = [Kb::btn(\App\Bot\I18n::get('ui349'), "pj:dn:$id:$n")];
        } elseif ((int) $mine['current_step'] < $n) {
            $t .= \App\Bot\I18n::get('ui350');
        } else {
            $t .= \App\Bot\I18n::get('ui351');
        }
        $nav = [];
        $nav[] = $n > 1 ? Kb::btn(\App\Bot\I18n::get('ui130'), "pj:st:$id:" . ($n - 1)) : Kb::btn('·', 'noop');
        $nav[] = $n < count($steps) ? Kb::btn(\App\Bot\I18n::get('ui131'), "pj:st:$id:" . ($n + 1)) : Kb::btn('·', 'noop');
        $kb[] = $nav;
        if ((int) $mine['current_step'] > count($steps) && $mine['status'] !== 'submitted' && $mine['status'] !== 'completed') {
            $kb[] = [Kb::btn(\App\Bot\I18n::get('ui345'), "pj:sub:$id")];
        }
        if (AiService::enabled()) {
            $kb[] = [Kb::btn(\App\Bot\I18n::get('ui352'), "ai:pj:$id")];
        }
        $kb[] = [Kb::btn(\App\Bot\I18n::get('ui353'), "pj:v:$id"), Kb::home()];
        $c->show($t, Kb::rows($kb));
    }

    private function stepDone(Ctx $c, int $id, int $n): void
    {
        $mine = $this->mine($c->uid(), $id);
        $count = (int) DB::val('SELECT COUNT(*) FROM project_steps WHERE project_id = ?', [$id]);
        // only the current step can be completed — steps can't be skipped
        if (!$mine || (int) $mine['current_step'] !== $n || $n > $count) {
            $c->toast(\App\Bot\I18n::get('ui354'), true);
            return;
        }
        DB::update('user_projects', ['current_step' => $n + 1], 'id = ?', [$mine['id']]);
        if ($n === $count) {
            $c->show(\App\Bot\I18n::get('ui355'), Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui356'), "pj:sub:$id")], [Kb::btn(\App\Bot\I18n::get('ui353'), "pj:v:$id")]]));
            return;
        }
        $this->step($c, $id, $n + 1);
    }

    private function submitMenu(Ctx $c, int $id): void
    {
        $mine = $this->mine($c->uid(), $id);
        $count = (int) DB::val('SELECT COUNT(*) FROM project_steps WHERE project_id = ?', [$id]);
        if (!$mine || (int) $mine['current_step'] <= $count || in_array($mine['status'], ['submitted', 'completed'], true)) {
            $c->toast(\App\Bot\I18n::get('ui357'), true);
            return;
        }
        $c->show(
            \App\Bot\I18n::get('ui358'),
            Kb::rows([
                [Kb::btn(\App\Bot\I18n::get('ui359'), "pj:k:$id:github")],
                [Kb::btn(\App\Bot\I18n::get('ui360'), "pj:k:$id:file")],
                [Kb::btn(\App\Bot\I18n::get('ui361'), "pj:k:$id:code")],
                [Kb::btn(\App\Bot\I18n::get('ui58'), "pj:v:$id")],
            ])
        );
    }

    private function askSubmission(Ctx $c, int $id, string $kind): void
    {
        if (!in_array($kind, ['github', 'file', 'code'], true)) {
            return;
        }
        $c->setState('pjs', ['id' => $id, 'kind' => $kind]);
        $msg = match ($kind) {
            'github' => \App\Bot\I18n::get('ui362'),
            'file' => \App\Bot\I18n::get('ui363') . implode(', ', self::FILE_EXT) . ').',
            default => \App\Bot\I18n::get('ui364'),
        };
        $c->show($msg . \App\Bot\I18n::get('ui365'), Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui58'), "pj:v:$id")]]));
    }

    public function onText(Ctx $c, string $state, array $d): bool
    {
        $id = (int) ($d['id'] ?? 0);
        $mine = $this->mine($c->uid(), $id);
        $p = \App\Services\Access::canOpenProject($c->uid(),$id)?$this->project($id):null;
        if (!$mine || !$p || in_array($mine['status'], ['submitted', 'completed'], true)) {
            $c->clearState();
            return false;
        }
        if (!Security::rateLimit('pjs:' . $c->uid(), 5, 300)) {
            $c->reply(\App\Bot\I18n::get('ui366'));
            return true;
        }
        $kind = (string) $d['kind'];
        $content = '';
        $fileId = null;

        if ($kind === 'github') {
            $url = trim($c->text);
            if (!preg_match('~^https://github\.com/[A-Za-z0-9_.-]{1,39}/[A-Za-z0-9_.-]{1,100}/?$~', $url)) {
                $c->reply(\App\Bot\I18n::get('ui367'));
                return true;
            }
            $content = rtrim($url, '/');
        } elseif ($kind === 'file') {
            $doc = $c->update['message']['document'] ?? null;
            if (!$doc) {
                $c->reply(\App\Bot\I18n::get('ui368'));
                return true;
            }
            $ext = strtolower(pathinfo((string) ($doc['file_name'] ?? ''), PATHINFO_EXTENSION));
            if (!in_array($ext, self::FILE_EXT, true)) {
                $c->reply(\App\Bot\I18n::get('ui369') . implode(', ', self::FILE_EXT));
                return true;
            }
            if ((int) ($doc['file_size'] ?? 0) > self::MAX_FILE) {
                $c->reply(\App\Bot\I18n::get('ui370'));
                return true;
            }
            $fileId = mb_substr((string) $doc['file_id'], 0, 200);
            $content = Security::cleanText((string) ($doc['file_name'] ?? 'file'), 200);
        } else {
            $content = trim($c->text);
            if (mb_strlen($content) < 20 || mb_strlen($content) > 12000) {
                $c->reply(\App\Bot\I18n::get('ui371'));
                return true;
            }
        }

        $subId = DB::insert('project_submissions', ['user_project_id' => $mine['id'], 'user_id' => $c->uid(), 'kind' => $kind, 'content' => $content, 'telegram_file_id' => $fileId]);
        DB::update('user_projects', ['status' => 'submitted'], 'id = ?', [$mine['id']]);
        $c->clearState();

        $t = \App\Bot\I18n::get('ui372');
        // AI can read text/code; it cannot open repositories or archives, so it only comments on pasted code.
        if ($kind === 'code' && AiService::enabled()) {
            $c->tg->call('sendChatAction', ['chat_id' => $c->chatId, 'action' => 'typing']);
            $r = AiService::ask($c->user, 'review', 'project', $id, "" . \App\Bot\I18n::get('ui548') . ":\n```\n$content\n```");
            if ($r['ok']) {
                DB::update('project_submissions', ['ai_feedback' => $r['text']], 'id = ?', [$subId]);
                $t .= \App\Bot\I18n::get('ui373') . AiService::render($r['text']);
            }
        }
        $c->reply(str_cut($t, 3900), Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui353'), "pj:v:$id"), Kb::home()]]));
        return true;
    }

    private function portfolio(Ctx $c): void
    {
        $rows = DB::all(
            "SELECT p.title, p.skills_required, up.completed_at,
                    (SELECT s.content FROM project_submissions s WHERE s.user_project_id = up.id AND s.kind = 'github' ORDER BY s.id DESC LIMIT 1) AS repo,
                    (SELECT s.score FROM project_submissions s WHERE s.user_project_id = up.id AND s.status = 'reviewed' ORDER BY s.id DESC LIMIT 1) AS score
             FROM user_projects up JOIN projects p ON p.id = up.project_id WHERE up.user_id = ? AND up.status = 'completed' ORDER BY up.completed_at DESC",
            [$c->uid()]
        );
        $t = \App\Bot\I18n::get('ui374');
        if (!$rows) {
            $t .= \App\Bot\I18n::get('ui375');
        }
        foreach ($rows as $r) {
            $t .= "\n✅ <b>" . Fmt::esc($r['title']) . \App\Bot\I18n::get('ui376') . fa_num((int) $r['score']) . ($r['repo'] ? "\n   🔗 " . Fmt::esc($r['repo']) : '');
        }
        $skills = DB::all("SELECT skill, level FROM user_skills WHERE user_id = ? AND source = 'project' ORDER BY level DESC, skill LIMIT 12", [$c->uid()]);
        if ($skills) {
            $t .= \App\Bot\I18n::get('ui377') . implode("\n", array_map(fn($s) => '• ' . Fmt::esc($s['skill']) . ' ' . str_repeat('▰', (int) $s['level']) . str_repeat('▱', 5 - (int) $s['level']), $skills));
        }
        $c->show(str_cut($t, 3900), Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui329'), 'pj:l:1'), Kb::home()]]));
    }
}
