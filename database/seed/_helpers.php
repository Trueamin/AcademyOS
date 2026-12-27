<?php
/**
 * Tiny DSL used by the content seed files.
 *   T('متن')                         text block         (**bold**  __italic__  `code`)
 *   CODE('python', $code, [explain]) code block with line-by-line notes
 *   TIP('..') / WARN('..')           callout blocks
 *   MCQ / TF / SHORT                 exercises
 *   LESSON(...)                      one lesson with its blocks and exercises
 */

function T(string $body): array { return ['type' => 'text', 'body' => $body]; }
function TIP(string $body): array { return ['type' => 'tip', 'body' => $body]; }
function WARN(string $body): array { return ['type' => 'warning', 'body' => $body]; }
function CODE(string $lang, string $code, array $explain = [], string $title = ''): array
{
    return ['type' => 'code', 'lang' => $lang, 'code' => rtrim($code), 'explain' => $explain, 'title' => $title];
}

function MCQ(string $q, array $options, int $answer, string $explanation, string $concept, int $diff = 2, array $hints = []): array
{
    return ['type' => 'mcq', 'question' => $q, 'options' => $options, 'answer' => (string) $answer, 'explanation' => $explanation, 'concept' => $concept, 'difficulty' => $diff, 'hints' => $hints];
}

function TF(string $q, bool $answer, string $explanation, string $concept, int $diff = 1, array $hints = []): array
{
    return ['type' => 'tf', 'question' => $q, 'options' => null, 'answer' => $answer ? 'true' : 'false', 'explanation' => $explanation, 'concept' => $concept, 'difficulty' => $diff, 'hints' => $hints];
}

/** @param string|string[] $answers accepted answers (one per line in DB) */
function SHORT(string $q, string|array $answers, string $explanation, string $concept, int $diff = 2, array $hints = []): array
{
    return ['type' => 'short', 'question' => $q, 'options' => null, 'answer' => implode("\n", (array) $answers), 'explanation' => $explanation, 'concept' => $concept, 'difficulty' => $diff, 'hints' => $hints];
}

function LESSON(string $title, string $summary, int $minutes, int $xp, array $blocks, array $exercises, string $concept): array
{
    return ['title' => $title, 'summary' => $summary, 'minutes' => $minutes, 'xp' => $xp, 'blocks' => $blocks, 'exercises' => $exercises, 'concept' => $concept];
}

function CHAPTER(string $title, string $desc, string $level, int $stage, array $lessons): array
{
    return ['title' => $title, 'desc' => $desc, 'level' => $level, 'stage' => $stage, 'lessons' => $lessons];
}
