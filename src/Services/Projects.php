<?php
declare(strict_types=1);

namespace App\Services;

use App\Bot\Telegram;
use App\Core\DB;

/** Project review workflow shared by the admin panel (and tests). */
final class Projects
{
    public const PASS_SCORE = 60;

    /**
     * Record a human review. score ≥ 60 and $approve → project completed (XP + skills + portfolio), otherwise "needs changes".
     * Idempotent for XP: the reward is paid once per user/project.
     * @return array{ok:bool, error?:string, completed?:bool}
     */
    public static function review(int $submissionId, int $score, string $note, bool $approve): array
    {
        $sub = DB::row('SELECT * FROM project_submissions WHERE id = ?', [$submissionId]);
        if (!$sub) {
            return ['ok' => false, 'error' => \App\Bot\I18n::get('ui477')];
        }
        $up = DB::row('SELECT * FROM user_projects WHERE id = ?', [$sub['user_project_id']]);
        $project = $up ? DB::row('SELECT * FROM projects WHERE id = ?', [$up['project_id']]) : null;
        if (!$up || !$project) {
            return ['ok' => false, 'error' => \App\Bot\I18n::get('ui333')];
        }
        $score = max(0, min(100, $score));
        $completed = $approve && $score >= self::PASS_SCORE;
        $note = mb_substr(trim($note), 0, 1500);

        DB::update('project_submissions', ['status' => 'reviewed', 'score' => $score, 'reviewer_note' => $note], 'id = ?', [$submissionId]);

        $uid = (int) $up['user_id'];
        $tid = (int) DB::val('SELECT telegram_id FROM users WHERE id = ? AND bot_blocked = 0', [$uid]);
        \App\Bot\I18n::select(DB::row('SELECT language_code FROM users WHERE id=?',[$uid])??[]);
        $msg = '';
        if ($completed) {
            $first = DB::exec("UPDATE user_projects SET status = 'completed', completed_at = NOW() WHERE id = ? AND status <> 'completed'", [$up['id']]) > 0;
            $xp = 0;
            if ($first) {
                $xp = (int) $project['xp_reward'];
                Gamify::award($uid, $xp, 'project', 'project', (int) $project['id']);
                foreach (array_filter(array_map('trim', preg_split('/\R/u', (string) $project['skills_required']) ?: [])) as $skill) {
                    $lvl = min(5, (int) $project['difficulty'] + 1);
                    DB::exec(
                        "INSERT INTO user_skills (user_id, skill, level, source) VALUES (?, ?, ?, 'project')
                         ON DUPLICATE KEY UPDATE level = GREATEST(level, VALUES(level)), source = 'project'",
                        [$uid, mb_substr($skill, 0, 60), $lvl]
                    );
                }
                Events::record(null, $uid, 'projects_completed');
            }
            $msg = \App\Bot\I18n::get('ui478') . Fmt::esc($project['title']) . \App\Bot\I18n::get('ui479') . fa_num($score) . '/'.fa_num(100) . ($xp ? "\n⭐ +" . fa_num($xp) . ' XP' : '')
                . \App\Bot\I18n::get('ui480');
        } else {
            DB::update('user_projects', ['status' => 'needs_changes'], 'id = ? AND status <> \'completed\'', [$up['id']]);
            $msg = \App\Bot\I18n::get('ui481') . Fmt::esc($project['title']) . \App\Bot\I18n::get('ui482') . fa_num($score) . '/'.fa_num(100);
        }
        if ($note !== '') {
            $msg .= \App\Bot\I18n::get('ui483') . Fmt::esc($note);
        }
        if (!$completed) {
            $msg .= \App\Bot\I18n::get('ui484');
        }
        if ($tid > 0) {
            Telegram::fromSettings()->send($tid, $msg);
        }
        return ['ok' => true, 'completed' => $completed];
    }
}
