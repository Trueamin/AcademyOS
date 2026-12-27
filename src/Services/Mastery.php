<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Per-concept mastery + SM-2 style spaced-repetition scheduling.
 * Part 1 records every answer; Part 2's review module reads `due_at`.
 */
final class Mastery
{
    public static function record(int $userId, ?int $conceptId, bool $correct, int $hintsUsed = 0): void
    {
        if (!$conceptId) {
            return;
        }
        $r = DB::row('SELECT * FROM user_concepts WHERE user_id = ? AND concept_id = ?', [$userId, $conceptId]) ?: [
            'mastery' => 0, 'ease' => 2.5, 'interval_days' => 0, 'repetitions' => 0, 'lapses' => 0, 'correct_count' => 0, 'wrong_count' => 0,
        ];
        $mastery = (int) $r['mastery'];
        $ease = (float) $r['ease'];
        $interval = (int) $r['interval_days'];
        $reps = (int) $r['repetitions'];
        $lapses = (int) $r['lapses'];
        $cc = (int) $r['correct_count'];
        $wc = (int) $r['wrong_count'];

        if ($correct) {
            $cc++;
            // answering with hints counts as a weaker recall: smaller mastery gain, shorter interval, no ease bonus
            $gain = max(6, (int) round((100 - $mastery) * 0.3));
            $mastery = min(100, $mastery + ($hintsUsed > 0 ? (int) ceil($gain / 2) : $gain));
            $interval = match (true) {
                $reps === 0 => 1,
                $reps === 1 => 3,
                default => (int) max(1, round($interval * $ease)),
            };
            if ($hintsUsed > 0) {
                $interval = max(1, (int) floor($interval * 0.6));
            }
            $reps++;
            $ease = $hintsUsed > 0 ? $ease : min(3.0, $ease + 0.1);
            $due = date('Y-m-d H:i:s', strtotime("+{$interval} days"));
        } else {
            $wc++;
            $lapses++;
            $mastery = max(0, $mastery - 20);
            $reps = 0;
            $interval = 0;
            $ease = max(1.3, $ease - 0.2);
            $due = date('Y-m-d H:i:s', strtotime('+4 hours'));
        }

        DB::upsert('user_concepts', [
            'user_id' => $userId, 'concept_id' => $conceptId, 'mastery' => $mastery, 'ease' => round($ease, 2),
            'interval_days' => $interval, 'repetitions' => $reps, 'lapses' => $lapses,
            'correct_count' => $cc, 'wrong_count' => $wc, 'due_at' => $due, 'last_reviewed_at' => now(),
        ], ['mastery', 'ease', 'interval_days', 'repetitions', 'lapses', 'correct_count', 'wrong_count', 'due_at', 'last_reviewed_at']);
    }

    /** Weakest concepts for a user (lowest mastery with at least one wrong answer). */
    public static function weakest(int $userId, int $limit = 3): array
    {
        return DB::all(
            'SELECT c.id, c.title, uc.mastery FROM user_concepts uc JOIN concepts c ON c.id = uc.concept_id
             WHERE uc.user_id = ? AND uc.wrong_count > 0 AND uc.mastery < 70 ORDER BY uc.mastery ASC, uc.wrong_count DESC LIMIT ' . (int) $limit,
            [$userId]
        );
    }
}
