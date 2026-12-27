<?php
declare(strict_types=1);

namespace App\Bot\Modules;

use App\Bot\Ctx;
use App\Bot\Kb;
use App\Bot\Module;
use App\Core\DB;
use App\Core\Settings;
use App\Services\Events;
use App\Services\Fmt;

/** 🎮 Achievements, missions, leaderboards and friend invites. */
final class GameModule extends Module
{
    public static function prefix(): string
    {
        return 'gm';
    }

    public function commands(): array
    {
        return ['missions' => \App\Bot\I18n::get('ui97'), 'top' => \App\Bot\I18n::get('ui98')];
    }

    public function onCommand(Ctx $c, string $cmd, string $arg): bool
    {
        if ($cmd === 'missions') {
            $this->missions($c);
            return true;
        }
        if ($cmd === 'top') {
            $this->leaderboard($c, 'all');
            return true;
        }
        return false;
    }

    public function menuRows(Ctx $c): array
    {
        return [[28, [Kb::btn(\App\Bot\I18n::get('ui99'), 'gm:ms'), Kb::btn(\App\Bot\I18n::get('ui100'), 'gm:ach')]], [29, [Kb::btn(\App\Bot\I18n::get('ui101'), 'gm:inv')]]];
    }

    public function callback(Ctx $c, string $action, array $args): void
    {
        match ($action) {
            'ms' => $this->missions($c),
            'ach' => $this->achievements($c),
            'lb' => $this->leaderboard($c, (string) ($args[0] ?? 'all')),
            'inv' => $this->invite($c),
            default => $this->missions($c),
        };
    }

    private function missions(Ctx $c): void
    {
        $t = \App\Bot\I18n::get('ui102');
        $cur = '';
        foreach (Events::missionsFor($c->uid()) as $m) {
            if ($cur !== $m['type']) {
                $cur = $m['type'];
                $t .= "\n" . ($cur === 'daily' ? \App\Bot\I18n::get('ui103') : \App\Bot\I18n::get('ui104')) . "\n";
            }
            $t .= ($m['done'] ? '✅ ' : '▫️ ') . Fmt::esc($m['title']) . ' — ' . fa_num($m['progress']) . '/' . fa_num((int) $m['target'])
                . ' · +' . fa_num((int) $m['xp_reward']) . " XP\n";
        }
        if ($cur === '') {
            $t .= \App\Bot\I18n::get('ui105');
        }
        $c->show($t, Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui100'), 'gm:ach'), Kb::home()]]));
    }

    private function achievements(Ctx $c): void
    {
        $uid = $c->uid();
        $rows = DB::all(
            'SELECT a.*, ua.earned_at FROM achievements a LEFT JOIN user_achievements ua ON ua.achievement_id = a.id AND ua.user_id = ? ORDER BY (ua.earned_at IS NULL), a.sort, a.threshold',
            [$uid]
        );
        $earned = count(array_filter($rows, fn($r) => $r['earned_at']));
        $t = \App\Bot\I18n::get('ui106') . fa_num($earned) . \App\Bot\I18n::get('ui78') . fa_num(count($rows)) . "\n\n";
        $vals = [];
        foreach ($rows as $a) {
            if ($a['earned_at']) {
                $t .= $a['icon'] . ' <b>' . Fmt::esc($a['title']) . '</b> ✓' . "\n";
            } else {
                $vals[$a['metric']] ??= Events::metricValue($uid, $a['metric']);
                $t .= '🔒 ' . Fmt::esc($a['title']) . ' <i>(' . fa_num(min($vals[$a['metric']], (int) $a['threshold'])) . '/' . fa_num((int) $a['threshold']) . ' — ' . Fmt::esc($a['description']) . ")</i>\n";
            }
        }
        $c->show(str_cut($t, 3900), Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui99'), 'gm:ms'), Kb::home()]]));
    }

    private function leaderboard(Ctx $c, string $scope): void
    {
        $uid = $c->uid();
        $titles = ['all' => \App\Bot\I18n::get('ui107'), 'week' => \App\Bot\I18n::get('ui108'), 'month' => \App\Bot\I18n::get('ui109'), 'friends' => \App\Bot\I18n::get('ui110')];
        $scope = isset($titles[$scope]) ? $scope : 'all';
        $since = ['week' => date('Y-m-d', strtotime('monday this week')), 'month' => date('Y-m-01')][$scope] ?? null;

        if ($scope === 'friends') {
            $ids = DB::col('SELECT id FROM users WHERE referred_by = ?', [$uid]);
            $ref = DB::val('SELECT referred_by FROM users WHERE id = ?', [$uid]);
            if ($ref) {
                $ids[] = $ref;
            }
            $ids[] = $uid;
            $ids = array_values(array_unique(array_map('intval', $ids)));
            $in = implode(',', array_fill(0, count($ids), '?'));
            $list = DB::all("SELECT id, display_name, xp AS pts FROM users WHERE id IN ($in) AND is_banned = 0 ORDER BY xp DESC LIMIT 10", $ids);
            $mine = (int) DB::val('SELECT xp FROM users WHERE id = ?', [$uid]);
            $rank = 1 + (int) DB::val("SELECT COUNT(*) FROM users WHERE id IN ($in) AND xp > ?", array_merge($ids, [$mine]));
        } elseif ($since) {
            $list = DB::all(
                'SELECT u.id, u.display_name, SUM(x.amount) AS pts FROM xp_log x JOIN users u ON u.id = x.user_id
                 WHERE x.created_at >= ? AND u.is_banned = 0 GROUP BY u.id, u.display_name ORDER BY pts DESC, u.id ASC LIMIT 10',
                [$since]
            );
            $mine = (int) DB::val('SELECT COALESCE(SUM(amount),0) FROM xp_log WHERE user_id = ? AND created_at >= ?', [$uid, $since]);
            $rank = 1 + (int) DB::val(
                'SELECT COUNT(*) FROM (SELECT x.user_id FROM xp_log x JOIN users u ON u.id = x.user_id WHERE x.created_at >= ? AND u.is_banned = 0 GROUP BY x.user_id HAVING SUM(x.amount) > ?) t',
                [$since, $mine]
            );
        } else {
            $list = DB::all('SELECT id, display_name, xp AS pts FROM users WHERE is_banned = 0 AND xp > 0 ORDER BY xp DESC, id ASC LIMIT 10');
            $mine = (int) DB::val('SELECT xp FROM users WHERE id = ?', [$uid]);
            $rank = 1 + (int) DB::val('SELECT COUNT(*) FROM users WHERE is_banned = 0 AND xp > ?', [$mine]);
        }

        $t = \App\Bot\I18n::get('ui111') . $titles[$scope] . "\n\n";
        $medals = ['🥇', '🥈', '🥉'];
        foreach ($list as $i => $r) {
            $me = (int) $r['id'] === $uid ? ' ◀️' : '';
            $t .= ($medals[$i] ?? fa_num($i + 1) . '.') . ' ' . Fmt::esc(str_cut($r['display_name'], 22)) . ' — ' . fa_num((int) $r['pts']) . " XP$me\n";
        }
        if (!$list) {
            $t .= \App\Bot\I18n::get('ui112');
        }
        $t .= \App\Bot\I18n::get('ui113') . ($mine > 0 ? fa_num($rank) : '—') . \App\Bot\I18n::get('ui114') . fa_num($mine) . ' XP';
        $kb = [];
        foreach ($titles as $k => $label) {
            if ($k !== $scope) {
                $kb[] = Kb::btn($label, "gm:lb:$k");
            }
        }
        $c->show($t, Kb::rows([$kb, [Kb::home()]]));
    }

    public static function referralCode(int $uid): string
    {
        $code = (string) DB::val('SELECT referral_code FROM users WHERE id = ?', [$uid]);
        if ($code !== '') {
            return $code;
        }
        for ($i = 0; $i < 6; $i++) {
            $code = strtoupper(substr(bin2hex(random_bytes(5)), 0, 8));
            if (DB::exec('UPDATE users SET referral_code = ? WHERE id = ? AND referral_code IS NULL', [$code, $uid]) > 0) {
                return $code;
            }
            $existing = (string) DB::val('SELECT referral_code FROM users WHERE id = ?', [$uid]);
            if ($existing !== '') {
                return $existing;
            }
        }
        throw new \RuntimeException('could not allocate referral code');
    }

    private function invite(Ctx $c): void
    {
        $code = self::referralCode($c->uid());
        $bot = (string) Settings::get('bot_username', '');
        $n = (int) DB::val('SELECT COUNT(*) FROM users WHERE referred_by = ?', [$c->uid()]);
        $active = (int) DB::val("SELECT COUNT(DISTINCT u.id) FROM users u JOIN user_lessons l ON l.user_id = u.id AND l.status = 'completed' WHERE u.referred_by = ?", [$c->uid()]);
        $t = \App\Bot\I18n::get('ui115') . fa_num(self::REFERRAL_XP) . \App\Bot\I18n::get('ui116');
        $t .= $bot !== '' ? "🔗 " . \App\Bot\I18n::get('ui545') . ":\nhttps://t.me/$bot?start=ref_$code" : \App\Bot\I18n::get('ui117') . $code . '</code>';
        $t .= \App\Bot\I18n::get('ui118') . fa_num($n) . \App\Bot\I18n::get('ui119') . fa_num($active);
        $c->show($t, Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui120'), 'gm:lb:friends'), Kb::home()]]));
    }

    public const REFERRAL_XP = 50;
}
