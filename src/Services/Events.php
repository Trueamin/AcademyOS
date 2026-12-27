<?php
declare(strict_types=1);

namespace App\Services;

use App\Bot\Ctx;
use App\Core\DB;

/**
 * Learning events → missions + achievements.
 *
 * Modules call Events::record() after a *real* learning event (lesson completed, first-time correct
 * answer, review answered, challenge solved, …).  Missions count events inside their period
 * (day / ISO week); achievements are evaluated from the database itself, so they can never drift.
 */
final class Events
{
    /** Metrics that missions may use (also valid for achievements, plus xp/streak/paths_completed). */
    public const METRICS = [
        'lessons_completed' => 'درس تمام‌شده',
        'exercises_correct' => 'تمرین درست',
        'reviews_done' => 'مرور انجام‌شده',
        'challenges_solved' => 'چالش حل‌شده',
        'ai_questions' => 'پرسش از مربی',
        'code_passed' => 'تمرین کد قبول‌شده',
        'projects_completed' => 'پروژه تمام‌شده',
        'paths_completed' => 'مسیر تمام‌شده',
        'streak' => 'روزهای پیاپی (استریک)',
        'xp' => 'مجموع XP',
    ];

    public static function periodKey(string $type): string
    {
        return $type === 'weekly' ? date('o-\WW') : date('Y-m-d');
    }

    /** Current value of an achievement metric, straight from the DB. */
    public static function metricValue(int $uid, string $metric): int
    {
        return (int) match ($metric) {
            'lessons_completed' => DB::val("SELECT COUNT(*) FROM user_lessons WHERE user_id = ? AND status = 'completed'", [$uid]),
            'exercises_correct' => DB::val('SELECT COUNT(DISTINCT exercise_id) FROM exercise_attempts WHERE user_id = ? AND is_correct = 1', [$uid]),
            'streak' => DB::val('SELECT streak_best FROM users WHERE id = ?', [$uid]),
            'xp' => DB::val('SELECT xp FROM users WHERE id = ?', [$uid]),
            'projects_completed' => DB::val("SELECT COUNT(*) FROM user_projects WHERE user_id = ? AND status = 'completed'", [$uid]),
            'challenges_solved' => DB::val('SELECT COUNT(DISTINCT challenge_id) FROM challenge_submissions WHERE user_id = ? AND is_correct = 1', [$uid]),
            'paths_completed' => DB::val("SELECT COUNT(*) FROM user_paths WHERE user_id = ? AND status = 'completed'", [$uid]),
            'ai_questions' => DB::val("SELECT COUNT(*) FROM ai_messages WHERE user_id = ? AND role = 'user'", [$uid]),
            'code_passed' => DB::val('SELECT COUNT(DISTINCT a.exercise_id) FROM exercise_attempts a JOIN exercises e ON e.id = a.exercise_id WHERE a.user_id = ? AND a.is_correct = 1 AND e.type IN (\'code\',\'debug\')', [$uid]),
            default => 0,
        };
    }

    /**
     * Record one learning event. Returns the notice lines that were sent (useful for tests).
     * @return string[]
     */
    public static function record(?Ctx $c, int $uid, string $metric, int $n = 1): array
    {
        $notes = [];
        if ($metric === 'lessons_completed') {
            self::rewardReferrer($uid);
        }

        foreach (DB::all('SELECT * FROM missions WHERE is_active = 1 AND metric = ?', [$metric]) as $m) {
            $period = self::periodKey($m['type']);
            DB::exec('INSERT IGNORE INTO user_missions (user_id, mission_id, period_key, progress) VALUES (?, ?, ?, 0)', [$uid, $m['id'], $period]);
            DB::exec(
                'UPDATE user_missions SET progress = LEAST(progress + ?, ?) WHERE user_id = ? AND mission_id = ? AND period_key = ? AND completed_at IS NULL',
                [$n, (int) $m['target'], $uid, $m['id'], $period]
            );
            // completing is a compare-and-set so the reward can only be paid once
            $won = DB::exec(
                'UPDATE user_missions SET completed_at = NOW() WHERE user_id = ? AND mission_id = ? AND period_key = ? AND completed_at IS NULL AND progress >= ?',
                [$uid, $m['id'], $period, (int) $m['target']]
            );
            if ($won > 0) {
                Gamify::award($uid, (int) $m['xp_reward'], 'mission', 'mission', (int) $m['id']);
                $notes[] = \App\Bot\I18n::get('ui466') . Fmt::esc($m['title']) . \App\Bot\I18n::get('ui467') . fa_num((int) $m['xp_reward']) . ' XP';
            }
        }

        // achievements (loop because an achievement's XP reward can unlock an XP achievement)
        for ($round = 0; $round < 3; $round++) {
            $new = 0;
            $values = [];
            $rows = DB::all(
                'SELECT a.* FROM achievements a WHERE NOT EXISTS (SELECT 1 FROM user_achievements ua WHERE ua.user_id = ? AND ua.achievement_id = a.id) ORDER BY a.threshold',
                [$uid]
            );
            foreach ($rows as $a) {
                $values[$a['metric']] ??= self::metricValue($uid, $a['metric']);
                if ($values[$a['metric']] < (int) $a['threshold']) {
                    continue;
                }
                if (DB::exec('INSERT IGNORE INTO user_achievements (user_id, achievement_id) VALUES (?, ?)', [$uid, $a['id']]) > 0) {
                    $new++;
                    if ((int) $a['xp_reward'] > 0) {
                        Gamify::award($uid, (int) $a['xp_reward'], 'achievement', 'achievement', (int) $a['id']);
                        unset($values['xp']);
                    }
                    $notes[] = $a['icon'] . \App\Bot\I18n::get('ui468') . Fmt::esc($a['title']) . '</b>' . ((int) $a['xp_reward'] > 0 ? ' · +' . fa_num((int) $a['xp_reward']) . ' XP' : '');
                }
            }
            if ($new === 0) {
                break;
            }
        }

        if ($notes && $c) {
            $c->reply(implode("\n", $notes));
        }
        return $notes;
    }

    /** The inviter earns XP once, when the invited user completes their FIRST lesson (a real learning event). */
    private static function rewardReferrer(int $uid): void
    {
        $inviter = (int) DB::val('SELECT referred_by FROM users WHERE id = ?', [$uid]);
        if ($inviter <= 0 || self::metricValue($uid, 'lessons_completed') !== 1) {
            return;
        }
        if (DB::val("SELECT 1 FROM xp_log WHERE user_id = ? AND reason = 'referral' AND ref_id = ?", [$inviter, $uid])) {
            return;
        }
        Gamify::award($inviter, \App\Bot\Modules\GameModule::REFERRAL_XP, 'referral', 'user', $uid);
        $tid = (int) DB::val('SELECT telegram_id FROM users WHERE id = ? AND bot_blocked = 0', [$inviter]);
        if ($tid > 0) {
            \App\Bot\Telegram::fromSettings()->send($tid, \App\Bot\I18n::t(DB::row('SELECT language_code FROM users WHERE id=?',[$inviter])??[],'ui469') . fa_num(\App\Bot\Modules\GameModule::REFERRAL_XP) . ' XP');
        }
    }

    /** Missions of the current period for a user (rows created lazily so progress is always visible). */
    public static function missionsFor(int $uid): array
    {
        $out = [];
        foreach (DB::all('SELECT * FROM missions WHERE is_active = 1 ORDER BY FIELD(type, \'daily\', \'weekly\'), id') as $m) {
            $row = DB::row('SELECT progress, completed_at FROM user_missions WHERE user_id = ? AND mission_id = ? AND period_key = ?', [$uid, $m['id'], self::periodKey($m['type'])]);
            $out[] = $m + ['progress' => (int) ($row['progress'] ?? 0), 'done' => !empty($row['completed_at'])];
        }
        return $out;
    }
}
