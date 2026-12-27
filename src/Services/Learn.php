<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Read/write helpers for paths → chapters → lessons and a user's progress in them. */
final class Learn
{
    private const ORDER = 'c.stage ASC, c.sort ASC, c.id ASC, l.sort ASC, l.id ASC';

    /** Published paths that contain at least one published lesson. */
    public static function publishedPaths(): array
    {
        return DB::all(
            "SELECT p.*, (SELECT COUNT(*) FROM lessons l JOIN chapters c ON c.id = l.chapter_id
                          WHERE c.path_id = p.id AND l.status='published' AND c.status='published') AS lesson_count
             FROM paths p WHERE p.status = 'published'
             HAVING lesson_count > 0 ORDER BY p.sort ASC, p.id ASC"
        );
    }

    public static function path(int $id): ?array
    {
        return DB::row("SELECT * FROM paths WHERE id = ? AND status = 'published'", [$id]);
    }

    public static function lessonsOfPath(int $pathId): array
    {
        return DB::all(
            "SELECT l.id, l.title, l.summary, l.est_minutes, l.xp_reward, l.chapter_id, l.concept_id,
                    c.title AS chapter_title, c.stage, c.level AS chapter_level, c.path_id
             FROM lessons l JOIN chapters c ON c.id = l.chapter_id
             WHERE c.path_id = ? AND l.status = 'published' AND c.status = 'published'
             ORDER BY " . self::ORDER,
            [$pathId]
        );
    }

    public static function lesson(int $id): ?array
    {
        return DB::row(
            "SELECT l.*, c.path_id, c.title AS chapter_title, c.level AS chapter_level, p.title AS path_title, p.is_free
             FROM lessons l JOIN chapters c ON c.id = l.chapter_id JOIN paths p ON p.id = c.path_id
             WHERE l.id = ? AND l.status = 'published' AND c.status = 'published' AND p.status = 'published'",
            [$id]
        );
    }

    public static function completedIds(int $userId, ?int $pathId = null): array
    {
        if ($pathId === null) {
            return array_map('intval', DB::col("SELECT lesson_id FROM user_lessons WHERE user_id = ? AND status = 'completed'", [$userId]));
        }
        return array_map('intval', DB::col(
            "SELECT ul.lesson_id FROM user_lessons ul JOIN lessons l ON l.id = ul.lesson_id JOIN chapters c ON c.id = l.chapter_id
             WHERE ul.user_id = ? AND ul.status = 'completed' AND c.path_id = ?",
            [$userId, $pathId]
        ));
    }

    /** @return array{done:int,total:int,pct:float} */
    public static function progress(int $userId, int $pathId): array
    {
        $lessons = self::lessonsOfPath($pathId);
        $total = count($lessons);
        $ids = array_flip(array_column($lessons, 'id'));
        $done = count(array_filter(self::completedIds($userId, $pathId), fn($i) => isset($ids[$i])));
        return ['done' => $done, 'total' => $total, 'pct' => $total ? $done / $total * 100 : 0.0];
    }

    /**
     * Personalised "what next": the first unfinished lesson in a chapter at or above
     * the level the learner started this path at; falls back to any unfinished lesson.
     */
    public static function nextLesson(int $userId, int $pathId, ?string $startLevel = null): ?array
    {
        $lessons = self::lessonsOfPath($pathId);
        $done = array_flip(self::completedIds($userId, $pathId));
        $rank = Catalog::LEVEL_RANK[$startLevel ?? 'beginner'] ?? 1;
        foreach ($lessons as $l) {
            if (!isset($done[$l['id']]) && (Catalog::LEVEL_RANK[$l['chapter_level']] ?? 1) >= $rank) {
                return $l;
            }
        }
        foreach ($lessons as $l) {
            if (!isset($done[$l['id']])) {
                return $l;
            }
        }
        return null;
    }

    public static function lessonAfter(int $pathId, int $lessonId): ?array
    {
        $lessons = self::lessonsOfPath($pathId);
        foreach ($lessons as $i => $l) {
            if ((int) $l['id'] === $lessonId) {
                return $lessons[$i + 1] ?? null;
            }
        }
        return null;
    }

    public static function userPath(int $userId, int $pathId): ?array
    {
        return DB::row('SELECT * FROM user_paths WHERE user_id = ? AND path_id = ?', [$userId, $pathId]);
    }

    public static function activePaths(int $userId): array
    {
        return DB::all(
            "SELECT up.*, p.title, p.icon FROM user_paths up JOIN paths p ON p.id = up.path_id
             WHERE up.user_id = ? AND up.status = 'active' AND p.status = 'published'
             ORDER BY up.last_activity_at DESC, up.started_at DESC",
            [$userId]
        );
    }

    public static function enroll(array $user, int $pathId): array
    {
        $existing = self::userPath((int) $user['id'], $pathId);
        if ($existing) {
            DB::update('user_paths', ['status' => 'active', 'last_activity_at' => now()], 'id = ?', [$existing['id']]);
            return $existing;
        }
        $next = self::nextLesson((int) $user['id'], $pathId, $user['skill_level']);
        $id = DB::insert('user_paths', [
            'user_id' => $user['id'], 'path_id' => $pathId, 'start_level' => $user['skill_level'],
            'current_lesson_id' => $next['id'] ?? null, 'last_activity_at' => now(),
        ]);
        return DB::row('SELECT * FROM user_paths WHERE id = ?', [$id]);
    }

    /** Score paths for a user: interests, goal and level. Returns [pathId => score]. */
    public static function recommend(array $user): array
    {
        $interests = (array) json_dec($user['interests'] ?? null, []);
        $slugScore = [];
        foreach ($interests as $key) {
            foreach (Catalog::INTERESTS[$key][1] ?? [] as $slug) {
                $slugScore[$slug] = ($slugScore[$slug] ?? 0) + 10;
            }
        }
        $goalBoost = [
            'security' => ['cybersecurity' => 8, 'linux' => 5],
            'ai' => ['python' => 6, 'machine-learning' => 8, 'artificial-intelligence' => 8],
            'job' => ['git-github' => 3, 'sql' => 4, 'backend' => 3, 'frontend' => 3],
            'project' => ['full-stack' => 5, 'backend' => 3],
        ][$user['goal'] ?? ''] ?? [];

        $rank = Catalog::LEVEL_RANK[$user['skill_level'] ?? 'beginner'] ?? 1;
        $out = [];
        foreach (self::publishedPaths() as $p) {
            $s = ($slugScore[$p['slug']] ?? 0) + ($goalBoost[$p['slug']] ?? 0);
            $pr = Catalog::LEVEL_RANK[$p['level_from']] ?? 1;
            $s += $pr <= $rank ? 3 : -2 * ($pr - $rank);
            if ($p['slug'] === 'python' && $rank === 1) {
                $s += 2; // friendliest first language
            }
            $out[(int) $p['id']] = $s;
        }
        arsort($out);
        return $out;
    }
}
