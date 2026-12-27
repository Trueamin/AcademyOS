<?php
declare(strict_types=1);

namespace App\Seed;

use App\Core\DB;
use App\Core\Settings;

/**
 * Idempotent, insert-only seeder: never overwrites anything an admin has edited.
 * Content lives in database/seed/*.php (see _helpers.php for the DSL).
 */
final class Seeder
{
    /** @return array<string,int> counters of what was inserted */
    public static function run(bool $migrate = true): array
    {
        if ($migrate) \App\Install\Migrator::run();
        $dir = APP_ROOT . '/database/seed';
        require_once $dir . '/_helpers.php';
        $n = ['paths' => 0, 'concepts' => 0, 'chapters' => 0, 'lessons' => 0, 'exercises' => 0, 'placement' => 0,
            'achievements' => 0, 'missions' => 0, 'projects' => 0, 'challenges' => 0, 'code_exercises' => 0];
        foreach (['ai_enabled' => '0', 'ai_provider' => 'openai', 'ai_daily_limit' => '10', 'runner_provider' => 'none'] as $k => $v) {
            DB::exec('INSERT IGNORE INTO settings (`key`, `value`) VALUES (?, ?)', [$k, $v]);
        }

        foreach (['academy_name' => 'AcademyOS', 'welcome_text' => '', 'maintenance' => '0'] as $k => $v) {
            DB::exec('INSERT IGNORE INTO settings (`key`, `value`) VALUES (?, ?)', [$k, $v]);
        }
        Settings::flush();

        foreach ((array) require $dir . '/paths.php' as $p) {
            [$slug, $title, $subtitle, $desc, $icon, $cat, $level, $sort, $status] = $p;
            if (!DB::val('SELECT 1 FROM paths WHERE slug = ?', [$slug])) {
                DB::insert('paths', compact('slug', 'title', 'subtitle', 'icon') + [
                    'description' => $desc, 'category' => $cat, 'level_from' => $level, 'sort' => $sort, 'status' => $status,
                ]);
                $n['paths']++;
            }
        }

        if ((int) DB::val('SELECT COUNT(*) FROM placement_questions') === 0) {
            foreach ((array) require $dir . '/placement.php' as [$topic, $q, $opts, $ans, $exp, $diff]) {
                DB::insert('placement_questions', [
                    'topic' => $topic, 'question' => $q, 'options' => json_enc($opts), 'answer' => $ans, 'explanation' => $exp, 'difficulty' => $diff,
                ]);
                $n['placement']++;
            }
        }

        foreach (glob($dir . '/content_*.php') ?: [] as $file) {
            $data = require $file;
            $list = isset($data['path']) ? [$data] : $data;
            foreach ($list as $content) {
                self::seedPath($content, $n);
            }
        }
        self::seedPart2($dir, $n);
        return $n;
    }

    /** Part 2 content: coding exercises, challenges, achievements, missions, projects. */
    private static function seedPart2(string $dir, array &$n): void
    {
        $game = require $dir . '/part2_game.php';
        foreach ($game['achievements'] as [$code, $title, $desc, $icon, $metric, $thr, $xp, $sort]) {
            if (DB::exec('INSERT IGNORE INTO achievements (code, title, description, icon, metric, threshold, xp_reward, sort) VALUES (?,?,?,?,?,?,?,?)', [$code, $title, $desc, $icon, $metric, $thr, $xp, $sort]) > 0) {
                $n['achievements']++;
            }
        }
        foreach ($game['missions'] as [$code, $title, $type, $metric, $target, $xp]) {
            if (DB::exec('INSERT IGNORE INTO missions (code, title, type, metric, target, xp_reward) VALUES (?,?,?,?,?,?)', [$code, $title, $type, $metric, $target, $xp]) > 0) {
                $n['missions']++;
            }
        }

        $pr = require $dir . '/part2_practice.php';
        foreach ($pr['code'] as [$concept, $type, $lang, $diff, $q, $starter, $tests, $hints, $expl]) {
            if (DB::val('SELECT 1 FROM exercises WHERE type = ? AND question = ?', [$type, $q])) {
                continue;
            }
            DB::insert('exercises', [
                'lesson_id' => null, 'concept_id' => DB::val('SELECT id FROM concepts WHERE slug = ?', [$concept]) ?: null, 'type' => $type,
                'question' => $q, 'explanation' => $expl, 'hints' => json_enc($hints), 'difficulty' => $diff, 'xp' => 8 + $diff * 4,
                'language' => $lang, 'starter_code' => $starter, 'tests' => json_enc($tests),
            ]);
            $n['code_exercises']++;
        }
        foreach ($pr['challenges'] as [$slug, $title, $type, $lang, $diff, $q, $atype, $opts, $ans, $starter, $tests, $hints, $limit, $xp]) {
            if (DB::val('SELECT 1 FROM challenges WHERE slug = ?', [$slug])) {
                continue;
            }
            DB::insert('challenges', [
                'slug' => $slug, 'title' => $title, 'type' => $type, 'language' => $lang, 'difficulty' => $diff, 'question' => $q,
                'answer_type' => $atype, 'options' => $opts ? json_enc($opts) : null, 'answer' => $ans, 'starter_code' => $starter,
                'tests' => $tests ? json_enc($tests) : null, 'hints' => $hints ? json_enc($hints) : null, 'time_limit_sec' => $limit, 'xp' => $xp,
            ]);
            $n['challenges']++;
        }

        foreach ((array) require $dir . '/part2_projects.php' as $i => [$slug, $pathSlug, $title, $desc, $skills, $criteria, $out, $diff, $level, $xp, $steps]) {
            if (DB::val('SELECT 1 FROM projects WHERE slug = ?', [$slug])) {
                continue;
            }
            $pid = DB::insert('projects', [
                'path_id' => DB::val('SELECT id FROM paths WHERE slug = ?', [$pathSlug]) ?: null, 'slug' => $slug, 'title' => $title, 'description' => $desc,
                'skills_required' => implode("\n", $skills), 'criteria' => implode("\n", $criteria), 'expected_output' => $out,
                'difficulty' => $diff, 'min_level' => $level, 'xp_reward' => $xp, 'sort' => ($i + 1) * 10,
            ]);
            foreach ($steps as $si => [$st, $body]) {
                DB::insert('project_steps', ['project_id' => $pid, 'title' => $st, 'body' => $body, 'sort' => ($si + 1) * 10]);
            }
            $n['projects']++;
        }
    }

    private static function seedPath(array $c, array &$n): void
    {
        $pathId = (int) DB::val('SELECT id FROM paths WHERE slug = ?', [$c['path']]);
        if (!$pathId) {
            return;
        }
        $concepts = [];
        foreach ($c['concepts'] as $slug => [$title, $desc]) {
            $id = DB::val('SELECT id FROM concepts WHERE slug = ?', [$slug]);
            if (!$id) {
                $id = DB::insert('concepts', ['path_id' => $pathId, 'slug' => $slug, 'title' => $title, 'description' => $desc]);
                $n['concepts']++;
            }
            $concepts[$slug] = (int) $id;
        }

        foreach ($c['pool'] ?? [] as $e) {
            if (DB::val('SELECT 1 FROM exercises WHERE lesson_id IS NULL AND question = ?', [$e['question']])) {
                continue;
            }
            DB::insert('exercises', [
                'lesson_id' => null, 'concept_id' => $concepts[$e['concept']] ?? null, 'type' => $e['type'], 'question' => $e['question'],
                'options' => $e['options'] ? json_enc($e['options']) : null, 'answer' => $e['answer'], 'explanation' => $e['explanation'],
                'hints' => $e['hints'] ? json_enc($e['hints']) : null, 'difficulty' => $e['difficulty'], 'xp' => 3 + $e['difficulty'] * 2,
            ]);
            $n['exercises']++;
        }

        foreach ($c['chapters'] as $ci => $ch) {
            $chId = DB::val('SELECT id FROM chapters WHERE path_id = ? AND title = ?', [$pathId, $ch['title']]);
            if (!$chId) {
                $chId = DB::insert('chapters', [
                    'path_id' => $pathId, 'stage' => $ch['stage'], 'title' => $ch['title'], 'description' => $ch['desc'],
                    'level' => $ch['level'], 'sort' => ($ci + 1) * 10,
                ]);
                $n['chapters']++;
            }
            foreach ($ch['lessons'] as $li => $l) {
                if (DB::val('SELECT 1 FROM lessons WHERE chapter_id = ? AND title = ?', [$chId, $l['title']])) {
                    continue;
                }
                $lessonId = DB::insert('lessons', [
                    'chapter_id' => $chId, 'concept_id' => $concepts[$l['concept']] ?? null, 'title' => $l['title'],
                    'summary' => $l['summary'], 'blocks' => json_enc($l['blocks']), 'est_minutes' => $l['minutes'],
                    'xp_reward' => $l['xp'], 'sort' => ($li + 1) * 10,
                ]);
                $n['lessons']++;
                foreach ($l['exercises'] as $ei => $e) {
                    DB::insert('exercises', [
                        'lesson_id' => $lessonId, 'concept_id' => $concepts[$e['concept']] ?? null, 'type' => $e['type'],
                        'question' => $e['question'], 'options' => $e['options'] ? json_enc($e['options']) : null,
                        'answer' => $e['answer'], 'explanation' => $e['explanation'],
                        'hints' => $e['hints'] ? json_enc($e['hints']) : null, 'difficulty' => $e['difficulty'],
                        'xp' => 3 + $e['difficulty'] * 2, 'sort' => ($ei + 1) * 10,
                    ]);
                    $n['exercises']++;
                }
            }
        }
    }
}
