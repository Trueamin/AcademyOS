<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * XP, levels and streaks.  XP is only ever awarded for real learning events
 * (lesson completed, exercise answered correctly the first time, placement, …) —
 * never for opening the bot or tapping buttons.
 */
final class Gamify
{
    private static function titles(): array {return [1 => \App\Bot\I18n::get('ui449'), 3 => \App\Bot\I18n::get('ui450'), 5 => \App\Bot\I18n::get('ui451'), 8 => \App\Bot\I18n::get('ui452'), 12 => \App\Bot\I18n::get('ui453'), 18 => \App\Bot\I18n::get('ui454'), 25 => \App\Bot\I18n::get('ui455')];}

    public static function levelFor(int $xp): int
    {
        return (int) floor(sqrt($xp / 50)) + 1;
    }

    public static function xpForLevel(int $level): int
    {
        return 50 * (($level - 1) ** 2);
    }

    public static function title(int $level): string
    {
        $t = self::titles()[1];
        foreach (self::titles() as $min => $name) {
            if ($level >= $min) {
                $t = $name;
            }
        }
        return $t;
    }

    /** @return array{xp:int, level:int, leveled_up:bool} */
    public static function award(int $userId, int $amount, string $reason, ?string $refType = null, ?int $refId = null): array
    {
        $before = (int) DB::val('SELECT xp FROM users WHERE id = ?', [$userId]);
        if ($amount <= 0) {
            return ['xp' => $before, 'level' => self::levelFor($before), 'leveled_up' => false];
        }
        DB::exec('UPDATE users SET xp = xp + ? WHERE id = ?', [$amount, $userId]);
        DB::insert('xp_log', ['user_id' => $userId, 'amount' => $amount, 'reason' => $reason, 'ref_type' => $refType, 'ref_id' => $refId]);
        $after = $before + $amount;
        return ['xp' => $after, 'level' => self::levelFor($after), 'leveled_up' => self::levelFor($after) > self::levelFor($before)];
    }

    /** Update daily streak. Call after a meaningful learning action. */
    public static function touchStreak(int $userId): int
    {
        $u = DB::row('SELECT streak_current, streak_best, last_active_date FROM users WHERE id = ?', [$userId]);
        if (!$u) {
            return 0;
        }
        $today = date('Y-m-d');
        if ($u['last_active_date'] === $today) {
            return (int) $u['streak_current'];
        }
        $streak = $u['last_active_date'] === date('Y-m-d', strtotime('-1 day')) ? (int) $u['streak_current'] + 1 : 1;
        DB::update('users', [
            'streak_current' => $streak,
            'streak_best' => max($streak, (int) $u['streak_best']),
            'last_active_date' => $today,
        ], 'id = ?', [$userId]);
        return $streak;
    }

    /** Streak as the user should see it right now (resets visually if a day was missed). */
    public static function liveStreak(array $user): int
    {
        $last = $user['last_active_date'] ?? null;
        if ($last === date('Y-m-d') || $last === date('Y-m-d', strtotime('-1 day'))) {
            return (int) $user['streak_current'];
        }
        return 0;
    }

    /** @return array{level:int, into:int, need:int, pct:float} */
    public static function progress(int $xp): array
    {
        $lvl = self::levelFor($xp);
        $base = self::xpForLevel($lvl);
        $need = self::xpForLevel($lvl + 1) - $base;
        $into = $xp - $base;
        return ['level' => $lvl, 'into' => $into, 'need' => $need, 'pct' => $need > 0 ? $into / $need * 100 : 100];
    }
}
