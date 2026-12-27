<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Content access rules. Free paths are open to everybody.  Paid paths require an
 * active subscription (plan with unlocks_all_paths) or an individual purchase/gift.
 * The purchase flow itself is built in Part 3 — the check is already real.
 */
final class Access
{
    public static function canOpenLesson(int $uid,int $id): bool
    {
        $l=Learn::lesson($id);
        return $l && self::canOpenPath($uid,['id'=>$l['path_id'],'is_free'=>$l['is_free']]);
    }
    public static function canOpenExercise(int $uid,int $id): bool
    {
        $e=DB::row("SELECT e.lesson_id,c.path_id FROM exercises e LEFT JOIN concepts c ON c.id=e.concept_id WHERE e.id=? AND e.status='published'",[$id]);
        if (!$e) return false;
        if ($e['lesson_id']) return self::canOpenLesson($uid,(int)$e['lesson_id']);
        if (!$e['path_id']) return true;
        $p=DB::row('SELECT * FROM paths WHERE id=?',[$e['path_id']]);
        return $p && self::canOpenPath($uid,$p);
    }
    public static function canOpenProject(int $uid,int $id): bool
    {
        $p=DB::row("SELECT pr.path_id,p.is_free FROM projects pr LEFT JOIN paths p ON p.id=pr.path_id WHERE pr.id=? AND pr.status='published'",[$id]);
        return $p && (!$p['path_id'] || ($p['is_free']!==null && self::canOpenPath($uid,['id'=>$p['path_id'],'is_free'=>$p['is_free']])));
    }
    public static function canOpenPath(int $userId, array $path): bool
    {
        if ((int) $path['is_free'] === 1) {
            return true;
        }
        if (DB::val('SELECT 1 FROM user_path_access WHERE user_id = ? AND path_id = ?', [$userId, $path['id']])) {
            return true;
        }
        return (bool) DB::val(
            "SELECT 1 FROM subscriptions s JOIN plans p ON p.id = s.plan_id
             WHERE s.user_id = ? AND s.status = 'active' AND s.ends_at > NOW() AND p.unlocks_all_paths = 1 LIMIT 1",
            [$userId]
        );
    }
}
