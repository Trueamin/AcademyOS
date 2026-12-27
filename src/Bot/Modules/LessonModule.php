<?php
declare(strict_types=1);

namespace App\Bot\Modules;

use App\Bot\Ctx;
use App\Bot\Kb;
use App\Bot\Module;
use App\Core\DB;
use App\Services\Access;
use App\Services\Events;
use App\Services\Fmt;
use App\Services\Gamify;
use App\Services\Learn;
use App\Services\LessonRenderer;
use App\Services\Mastery;

/**
 * Lesson viewer (paged cards) + end-of-lesson quiz.
 *
 * Adaptive behaviour: if the learner scores < 60 % the quiz automatically appends up to
 * 3 extra exercises from the *same concepts* they got wrong (remedial practice).
 * A lesson is completed only with ≥ 60 % (or by reading, if it has no exercises).
 * XP: lesson XP once; exercise XP only the first time an exercise is answered correctly.
 */
final class LessonModule extends Module
{
    private const PASS = 60;
    private const MAX_QUEUE = 6;
    private const REMEDIAL = 3;

    public static function prefix(): string
    {
        return 'ls';
    }

    public function states(): array
    {
        return ['quiz'];
    }

    public function callback(Ctx $c, string $action, array $args): void
    {
        $a0 = (int) ($args[0] ?? 0);
        $a1 = (int) ($args[1] ?? 0);
        if (in_array($action, ['q','fin'],true) && !Access::canOpenLesson($c->uid(),$a0)) {
            $c->reply(\App\Bot\I18n::get('ui121'), Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui122'),'sh:home')]])); return;
        }
        if (in_array($action,['a','h','n','r'],true)) {
            [$state,$d]=$c->state();
            if ($state==='quiz' && (!Access::canOpenLesson($c->uid(),(int)($d['lesson']??0)) || (isset($d['queue'][$d['i']]) && !Access::canOpenExercise($c->uid(),(int)$d['queue'][$d['i']])))) { $c->clearState(); $c->reply(\App\Bot\I18n::get('ui123'),Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui122'),'sh:home')]]));return; }
        }
        switch ($action) {
            case 'o': $this->open($c, $a0, 1); break;
            case 'p': $this->open($c, $a0, max(1, $a1)); break;
            case 'q': $this->startQuiz($c, $a0); break;
            case 'a': $this->answerChoice($c, $a0, $a1); break;
            case 'h': $this->hint($c, $a0); break;
            case 'n': $this->next($c); break;
            case 'r': $this->resumeQuestion($c); break;
            case 'x': $c->clearState(); $this->open($c, $a0, 1); break;
            case 'fin': $this->finishReading($c, $a0); break;
        }
    }

    /* ======================= lesson pages ======================= */

    public function open(Ctx $c, int $lessonId, int $page): void
    {
        $l = Learn::lesson($lessonId);
        if (!$l) {
            $c->toast(\App\Bot\I18n::get('ui124'), true);
            return;
        }
        if (!Access::canOpenPath($c->uid(), ['id' => $l['path_id'], 'is_free' => $l['is_free']])) {
            $c->show(\App\Bot\I18n::get('ui125'), Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui126'), 'sh:item:path:' . $l['path_id']), Kb::btn(\App\Bot\I18n::get('ui127'), 'sh:list:plan:1')], [Kb::btn(\App\Bot\I18n::get('ui128'), 'pa:list:1')]]));
            return;
        }
        $c->clearState();
        DB::exec("INSERT IGNORE INTO user_lessons (user_id, lesson_id, status) VALUES (?, ?, 'started')", [$c->uid(), $lessonId]);
        $c->refreshUser();
        $up = Learn::enroll($c->user, (int) $l['path_id']);
        DB::update('user_paths', ['current_lesson_id' => $lessonId, 'last_activity_at' => now()], 'id = ?', [$up['id']]);

        $pages = LessonRenderer::pages($l['blocks']);
        $total = count($pages);
        $page = min($page, $total);

        $t = '📖 <b>' . Fmt::esc($l['title']) . "</b>\n"
            . '<i>' . Fmt::esc($l['chapter_title']) . '</i> · ⏱ ' . fa_num($l['est_minutes']) . \App\Bot\I18n::get('ui52')
            . ($total > 1 ? \App\Bot\I18n::get('ui129') . fa_num($page) . \App\Bot\I18n::get('ui78') . fa_num($total) : '')
            . "\n\n" . $pages[$page - 1];

        $rows = [];
        if ($total > 1) {
            $nav = [];
            $nav[] = $page > 1 ? Kb::btn(\App\Bot\I18n::get('ui130'), "ls:p:$lessonId:" . ($page - 1)) : Kb::btn('·', 'noop');
            $nav[] = $page < $total ? Kb::btn(\App\Bot\I18n::get('ui131'), "ls:p:$lessonId:" . ($page + 1)) : Kb::btn('·', 'noop');
            $rows[] = $nav;
        }
        if ($page === $total) {
            $exCount = (int) DB::val("SELECT COUNT(*) FROM exercises WHERE lesson_id = ? AND status = 'published' AND type IN ('mcq','tf','short')", [$lessonId]);
            $done = DB::val("SELECT status FROM user_lessons WHERE user_id = ? AND lesson_id = ?", [$c->uid(), $lessonId]) === 'completed';
            if ($exCount > 0) {
                $rows[] = [Kb::btn(($done ? \App\Bot\I18n::get('ui132') : \App\Bot\I18n::get('ui133')) . ' (' . fa_num(min($exCount, self::MAX_QUEUE)) . \App\Bot\I18n::get('ui134'), "ls:q:$lessonId")];
            } elseif (!$done) {
                $rows[] = [Kb::btn(\App\Bot\I18n::get('ui135'), "ls:fin:$lessonId")];
            } else {
                $nx = Learn::lessonAfter((int) $l['path_id'], $lessonId);
                $rows[] = $nx ? [Kb::btn(\App\Bot\I18n::get('ui136'), 'ls:o:' . $nx['id'])] : [];
            }
            foreach (DB::all('SELECT title, url FROM lesson_resources WHERE lesson_id = ? ORDER BY sort, id LIMIT 3', [$lessonId]) as $r) {
                if (preg_match('~^https?://~i', $r['url'])) {
                    $rows[] = [Kb::url('📎 ' . str_cut($r['title'], 40), $r['url'])];
                }
            }
        }
        $rows[] = [Kb::btn(\App\Bot\I18n::get('ui137'), 'pa:cl:' . $l['chapter_id']), Kb::home()];
        $c->show($t, Kb::rows($rows));
    }

    /* ======================= quiz ======================= */

    private function startQuiz(Ctx $c, int $lessonId): void
    {
        $l = Learn::lesson($lessonId);
        if (!$l) {
            return;
        }
        $c->refreshUser();
        $target = ['beginner' => 2, 'intermediate' => 3, 'advanced' => 4][$c->user['skill_level']] ?? 2;
        $ex = DB::all(
            "SELECT id, difficulty FROM exercises WHERE lesson_id = ? AND status = 'published' AND type IN ('mcq','tf','short') ORDER BY sort, id",
            [$lessonId]
        );
        if (!$ex) {
            $this->finishReading($c, $lessonId);
            return;
        }
        // exercises closest to the learner's level first, then ascending difficulty
        usort($ex, fn($a, $b) => [abs($a['difficulty'] - $target), $a['difficulty']] <=> [abs($b['difficulty'] - $target), $b['difficulty']]);
        $ex = array_slice($ex, 0, self::MAX_QUEUE);
        usort($ex, fn($a, $b) => $a['difficulty'] <=> $b['difficulty']);

        $data = [
            'lesson' => $lessonId, 'queue' => array_map('intval', array_column($ex, 'id')), 'i' => 0,
            'res' => [], 'hints' => [], 'xp' => 0, 'remedial' => false, 'wrong_concepts' => [], 'levelup' => 0, 'fb' => false,
        ];
        $c->setState('quiz', $data);
        $this->showQuestion($c, $data);
    }

    private function exercise(int $id): ?array
    {
        return DB::row('SELECT e.*, COALESCE(e.concept_id, l.concept_id) AS cid FROM exercises e LEFT JOIN lessons l ON l.id = e.lesson_id WHERE e.id = ?', [$id]);
    }

    private function showQuestion(Ctx $c, array $data): void
    {
        if (!Access::canOpenLesson($c->uid(),(int)$data['lesson']) || !Access::canOpenExercise($c->uid(),(int)($data['queue'][$data['i']]??0))) {$c->clearState();$c->reply(\App\Bot\I18n::get('ui123'),Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui122'),'sh:home')]]));return;}
        $ex = $this->exercise((int) $data['queue'][$data['i']]);
        if (!$ex) {
            $this->next($c);
            return;
        }
        $n = count($data['queue']);
        $hints = (array) json_dec($ex['hints'], []);
        $used = (int) ($data['hints'][$ex['id']] ?? 0);

        $t = \App\Bot\I18n::get('ui138') . fa_num($data['i'] + 1) . \App\Bot\I18n::get('ui78') . fa_num($n) . '</b>'
            . ($data['remedial'] && $data['i'] >= $n - self::REMEDIAL ? \App\Bot\I18n::get('ui139') : '') . "\n"
            . bar($data['i'] / $n * 100) . "\n\n" . Fmt::md($ex['question']);

        $rows = [];
        if ($ex['type'] === 'mcq') {
            $opts = (array) json_dec($ex['options'], []);
            $t .= "\n";
            foreach ($opts as $i => $o) {
                $t .= "\n" . fa_num($i + 1) . '. ' . Fmt::md((string) $o);
            }
            $row = [];
            foreach (array_keys($opts) as $i) {
                $row[] = Kb::btn(fa_num($i + 1), 'ls:a:' . $ex['id'] . ':' . ($i + 1));
            }
            $rows[] = $row;
        } elseif ($ex['type'] === 'tf') {
            $rows[] = [Kb::btn(\App\Bot\I18n::get('ui140'), 'ls:a:' . $ex['id'] . ':1'), Kb::btn(\App\Bot\I18n::get('ui141'), 'ls:a:' . $ex['id'] . ':2')];
        } else {
            $t .= \App\Bot\I18n::get('ui142');
        }
        for ($i = 0; $i < $used; $i++) {
            $t .= \App\Bot\I18n::get('ui143') . fa_num($i + 1) . ':</b> ' . Fmt::md((string) $hints[$i]);
        }
        $extra = [];
        if ($used < count($hints)) {
            $extra[] = Kb::btn(\App\Bot\I18n::get('ui144') . fa_num($used + 1) . '/' . fa_num(count($hints)) . ')', 'ls:h:' . $ex['id']);
        }
        $extra[] = Kb::btn(\App\Bot\I18n::get('ui145'), 'ls:a:' . $ex['id'] . ':0');
        $rows[] = $extra;
        $rows[] = [Kb::btn(\App\Bot\I18n::get('ui146'), 'ls:x:' . $data['lesson'])];

        $data['fb'] = false;
        $c->setState('quiz', $data);
        $c->show($t, Kb::rows($rows));
    }

    private function hint(Ctx $c, int $exId): void
    {
        [$state, $data] = $c->state();
        if ($state !== 'quiz' || ($data['queue'][$data['i']] ?? 0) !== $exId || !empty($data['fb'])) {
            return;
        }
        $ex = $this->exercise($exId);
        $max = count((array) json_dec($ex['hints'] ?? null, []));
        $data['hints'][$exId] = min($max, (int) ($data['hints'][$exId] ?? 0) + 1);
        $this->showQuestion($c, $data);
    }

    private function answerChoice(Ctx $c, int $exId, int $choice): void
    {
        [$state, $data] = $c->state();
        if ($state !== 'quiz' || ($data['queue'][$data['i']] ?? 0) !== $exId) {
            $c->toast(\App\Bot\I18n::get('ui147'));
            return;
        }
        if (!empty($data['fb'])) {
            $c->toast(\App\Bot\I18n::get('ui148'));
            return;
        }
        $ex = $this->exercise($exId);
        if (!$ex) {
            return;
        }
        $ok = false;
        if ($choice > 0) {
            $ok = match ($ex['type']) {
                'mcq' => $choice === (int) $ex['answer'],
                'tf' => in_array($choice,[1,2],true) && ($choice === 1) === (strtolower(trim((string) $ex['answer'])) === 'true'),
                default => false,
            };
        }
        $this->grade($c, $data, $ex, $ok, (string) $choice);
    }

    public function onText(Ctx $c, string $state, array $data): bool
    {
        if ($state !== 'quiz') {
            return false;
        }
        if (!Access::canOpenLesson($c->uid(),(int)($data['lesson']??0)) || !Access::canOpenExercise($c->uid(),(int)($data['queue'][$data['i']]??0))) {$c->clearState();$c->reply(\App\Bot\I18n::get('ui123'));return true;}
        $ex = $this->exercise((int) ($data['queue'][$data['i']] ?? 0));
        if (!$ex || $ex['type'] !== 'short') {
            $c->reply(\App\Bot\I18n::get('ui149'));
            return true;
        }
        if (!empty($data['fb'])) {
            $c->reply(\App\Bot\I18n::get('ui150'));
            return true;
        }
        $given = $this->norm($c->text);
        $ok = false;
        foreach (preg_split('/\R/u', (string) $ex['answer']) ?: [] as $accepted) {
            if ($given !== '' && $given === $this->norm($accepted)) {
                $ok = true;
                break;
            }
        }
        $this->grade($c, $data, $ex, $ok, mb_substr($c->text, 0, 500));
        return true;
    }

    private function norm(string $s): string
    {
        $s = en_num(mb_strtolower(trim($s)));
        $s = strtr($s, ['ي' => 'ی', 'ك' => 'ک', "\u{200c}" => ' ']);
        return trim(preg_replace('/\s+/u', ' ', $s) ?? '');
    }

    private function grade(Ctx $c, array $data, array $ex, bool $ok, string $given): void
    {
        $exId = (int) $ex['id'];
        $hintsUsed = (int) ($data['hints'][$exId] ?? 0);
        $firstCorrect = $ok && !DB::val('SELECT 1 FROM exercise_attempts WHERE user_id = ? AND exercise_id = ? AND is_correct = 1 LIMIT 1', [$c->uid(), $exId]);

        DB::insert('exercise_attempts', [
            'user_id' => $c->uid(), 'exercise_id' => $exId, 'lesson_id' => $data['lesson'], 'is_correct' => $ok ? 1 : 0,
            'answer' => $given, 'hints_used' => $hintsUsed,
        ]);
        Mastery::record($c->uid(), $ex['cid'] ? (int) $ex['cid'] : null, $ok, $hintsUsed);

        $xp = 0;
        if ($firstCorrect) {
            $xp = max(1, $hintsUsed > 0 ? (int) floor($ex['xp'] / 2) : (int) $ex['xp']);
            $aw = Gamify::award($c->uid(), $xp, 'exercise', 'exercise', $exId);
            $data['xp'] += $xp;
            $data['levelup'] = max($data['levelup'], $aw['leveled_up'] ? $aw['level'] : 0);
            Events::record($c, $c->uid(), 'exercises_correct');
        }
        $data['res'][$exId] = $ok;
        if (!$ok && $ex['cid']) {
            $data['wrong_concepts'][] = (int) $ex['cid'];
        }
        $data['fb'] = true;
        $c->setState('quiz', $data);

        $t = $ok ? \App\Bot\I18n::get('ui151') . ($xp ? " +$xp XP" : '') : \App\Bot\I18n::get('ui152');
        if (!$ok) {
            $t .= \App\Bot\I18n::get('ui153') . $this->correctText($ex);
        }
        if (!empty($ex['explanation'])) {
            $t .= "\n\n🧠 " . Fmt::md($ex['explanation']);
        }
        $last = $data['i'] >= count($data['queue']) - 1;
        $c->show($t, Kb::rows([[Kb::btn($last ? \App\Bot\I18n::get('ui154') : \App\Bot\I18n::get('ui155'), 'ls:n')]]));
    }

    private function correctText(array $ex): string
    {
        if ($ex['type'] === 'mcq') {
            $opts = (array) json_dec($ex['options'], []);
            $i = (int) $ex['answer'];
            return fa_num($i) . '. ' . Fmt::md((string) ($opts[$i - 1] ?? ''));
        }
        if ($ex['type'] === 'tf') {
            return strtolower(trim((string) $ex['answer'])) === 'true' ? \App\Bot\I18n::get('ui156') : \App\Bot\I18n::get('ui157');
        }
        $first = preg_split('/\R/u', (string) $ex['answer'])[0] ?? '';
        return '<code>' . Fmt::esc($first) . '</code>';
    }

    private function next(Ctx $c): void
    {
        [$state, $data] = $c->state();
        if ($state !== 'quiz') {
            return;
        }
        if (empty($data['fb'])) {
            $c->toast(\App\Bot\I18n::get('ui158'));
            return;
        }
        $data['i']++;
        if ($data['i'] < count($data['queue'])) {
            $this->showQuestion($c, $data);
            return;
        }

        // queue exhausted → maybe add remedial exercises
        $correct = count(array_filter($data['res']));
        $pct = (int) round($correct / max(1, count($data['queue'])) * 100);
        if ($pct < self::PASS && !$data['remedial'] && $data['wrong_concepts']) {
            $cids = implode(',', array_map('intval', array_unique($data['wrong_concepts'])));
            $in = implode(',', array_map('intval', $data['queue']));
            $extra = DB::col(
                "SELECT id FROM exercises WHERE status='published' AND type IN ('mcq','tf','short') AND concept_id IN ($cids) AND id NOT IN ($in)
                 ORDER BY difficulty ASC, RAND() LIMIT " . self::REMEDIAL
            );
            $extra=array_values(array_filter($extra,fn($id)=>Access::canOpenExercise($c->uid(),(int)$id)));
            if ($extra) {
                $data['queue'] = [...$data['queue'], ...array_map('intval', $extra)];
                $data['remedial'] = true;
                $data['fb'] = false;
                $c->setState('quiz', $data);
                $c->show(
                    \App\Bot\I18n::get('ui159') . fa_num($pct) . \App\Bot\I18n::get('ui160'),
                    Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui155'), 'ls:r')]])
                );
                return;
            }
        }
        $this->finishQuiz($c, $data);
    }

    private function resumeQuestion(Ctx $c): void
    {
        [$state, $data] = $c->state();
        if ($state === 'quiz' && isset($data['queue'][$data['i']])) {
            $this->showQuestion($c, $data);
        }
    }

    private function finishQuiz(Ctx $c, array $data): void
    {
        $lessonId = (int) $data['lesson'];
        $l = Learn::lesson($lessonId);
        $total = count($data['queue']);
        $correct = count(array_filter($data['res']));
        $pct = (int) round($correct / max(1, $total) * 100);
        $pass = $pct >= self::PASS;

        DB::exec('UPDATE user_lessons SET attempts = attempts + 1, best_score = GREATEST(best_score, ?) WHERE user_id = ? AND lesson_id = ?', [$pct, $c->uid(), $lessonId]);

        $t = ($pass ? \App\Bot\I18n::get('ui161') : \App\Bot\I18n::get('ui162')) . "\n\n"
            . \App\Bot\I18n::get('ui163') . fa_num($pct) . \App\Bot\I18n::get('ui164') . bar($pct) . \App\Bot\I18n::get('ui165') . fa_num($correct) . \App\Bot\I18n::get('ui78') . fa_num($total);

        $xp = (int) $data['xp'];
        $level = (int) $data['levelup'];
        if ($pass && $l) {
            [$lessonXp, $lvl] = $this->completeLesson($c, $l, $pct);
            $xp += $lessonXp;
            $level = max($level, $lvl);
            if ($lessonXp > 0) {
                $t .= "\n\n🎁 <b>+" . fa_num($lessonXp) . \App\Bot\I18n::get('ui166') . ($pct === 100 ? \App\Bot\I18n::get('ui167') : '');
            }
        }
        if ($xp > 0) {
            $t .= \App\Bot\I18n::get('ui168') . fa_num($xp);
        }
        if ($level > 0) {
            $t .= \App\Bot\I18n::get('ui169') . fa_num($level) . \App\Bot\I18n::get('ui170') . Gamify::title($level);
        }
        $weak = array_unique($data['wrong_concepts']);
        if ($weak) {
            $titles = DB::col('SELECT title FROM concepts WHERE id IN (' . implode(',', array_map('intval', $weak)) . ')');
            if ($titles) {
                $t .= \App\Bot\I18n::get('ui171') . implode('، ', array_map([Fmt::class, 'esc'], $titles));
            }
        }

        $rows = [];
        if ($pass && $l) {
            $nx = Learn::lessonAfter((int) $l['path_id'], $lessonId);
            $rows[] = $nx ? [Kb::btn(\App\Bot\I18n::get('ui172') . str_cut($nx['title'], 24), 'ls:o:' . $nx['id'])] : [Kb::btn(\App\Bot\I18n::get('ui173'), 'pa:v:' . $l['path_id'])];
            $rows[] = [Kb::btn(\App\Bot\I18n::get('ui132'), "ls:q:$lessonId")];
        } else {
            $rows[] = [Kb::btn(\App\Bot\I18n::get('ui174'), "ls:o:$lessonId"), Kb::btn(\App\Bot\I18n::get('ui132'), "ls:q:$lessonId")];
        }
        $rows[] = [Kb::home()];
        $c->clearState();
        $c->show($t, Kb::rows($rows));
    }

    private function finishReading(Ctx $c, int $lessonId): void
    {
        $l = Learn::lesson($lessonId);
        if (!$l) {
            return;
        }
        if (!DB::val('SELECT 1 FROM user_lessons WHERE user_id=? AND lesson_id=?',[$c->uid(),$lessonId]) || DB::val("SELECT 1 FROM exercises WHERE lesson_id=? AND status='published' AND type IN ('mcq','tf','short') LIMIT 1",[$lessonId])) { $c->toast(\App\Bot\I18n::get('ui175'),true);return; }
        [$xp, $lvl] = $this->completeLesson($c, $l, 100);
        $t = \App\Bot\I18n::get('ui176') . ($xp ? "\n🎁 +" . fa_num($xp) . ' XP' : '');
        if ($lvl > 0) {
            $t .= \App\Bot\I18n::get('ui177') . fa_num($lvl) . ' — ' . Gamify::title($lvl);
        }
        $nx = Learn::lessonAfter((int) $l['path_id'], $lessonId);
        $rows = [$nx ? [Kb::btn(\App\Bot\I18n::get('ui136'), 'ls:o:' . $nx['id'])] : [Kb::btn(\App\Bot\I18n::get('ui173'), 'pa:v:' . $l['path_id'])], [Kb::home()]];
        $c->show($t, Kb::rows($rows));
    }

    /**
     * Marks the lesson completed, awards XP once, updates streak and advances the path pointer.
     * @return array{0:int,1:int} [xp awarded for the lesson, new level if levelled up else 0]
     */
    private function completeLesson(Ctx $c, array $lesson, int $pct): array
    {
        $uid = $c->uid();
        $lessonId = (int) $lesson['id'];
        DB::exec("INSERT IGNORE INTO user_lessons (user_id, lesson_id, status) VALUES (?, ?, 'started')", [$uid, $lessonId]);
        $already = DB::update('user_lessons', ['status' => 'completed', 'completed_at' => now()], 'user_id = ? AND lesson_id = ? AND status <> \'completed\'', [$uid, $lessonId])===0;

        $xp = 0;
        $lvl = 0;
        if (!$already) {
            $xp = (int) $lesson['xp_reward'] + ($pct === 100 ? 10 : 0);
            $aw = Gamify::award($uid, $xp, 'lesson', 'lesson', $lessonId);
            $lvl = $aw['leveled_up'] ? $aw['level'] : 0;
        }
        Gamify::touchStreak($uid);
        if (!$already) {
            Events::record($c, $uid, 'lessons_completed');
        }

        $up = Learn::userPath($uid, (int) $lesson['path_id']);
        if ($up) {
            $next = Learn::nextLesson($uid, (int) $lesson['path_id'], $up['start_level']);
            $upd = ['current_lesson_id' => $next['id'] ?? null, 'last_activity_at' => now()];
            if (!$next && $up['status'] !== 'completed') {
                $upd['status'] = 'completed';
                $upd['completed_at'] = now();
                $aw = Gamify::award($uid, 100, 'path_complete', 'path', (int) $lesson['path_id']);
                $xp += 100;
                $lvl = max($lvl, $aw['leveled_up'] ? $aw['level'] : 0);
            }
            DB::update('user_paths', $upd, 'id = ?', [$up['id']]);
            if (isset($upd['status'])) {
                Events::record($c, $uid, 'paths_completed');
            }
        }
        return [$xp, $lvl];
    }
}
