<?php
declare(strict_types=1);

namespace App\Services\Ai;

interface AiProvider
{
    /**
     * @param array<int, array{role:string, content:string}> $messages user/assistant turns (oldest first)
     * @return array{text:string, tokens_in:int, tokens_out:int}
     * @throws AiException
     */
    public function chat(string $system, array $messages, int $maxTokens): array;
}
