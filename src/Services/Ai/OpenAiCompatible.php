<?php
declare(strict_types=1);

namespace App\Services\Ai;

/** Works with OpenAI and every "OpenAI-compatible" gateway (OpenRouter, Together, local servers, …). */
final class OpenAiCompatible implements AiProvider
{
    public function __construct(private string $baseUrl, private string $apiKey, private string $model)
    {
    }

    public function chat(string $system, array $messages, int $maxTokens): array
    {
        $url = rtrim($this->baseUrl !== '' ? $this->baseUrl : 'https://api.openai.com/v1', '/') . '/chat/completions';
        $res = Http::json('POST', $url, ['Authorization: Bearer ' . $this->apiKey], [
            'model' => $this->model,
            'messages' => array_merge([['role' => 'system', 'content' => $system]], $messages),
            'max_tokens' => $maxTokens,
            'temperature' => 0.4,
        ]);
        $b = $res['body'];
        if ($res['status'] !== 200 || !is_array($b)) {
            throw new AiException('http ' . $res['status'] . ': ' . substr($b['error']['message'] ?? $res['raw'], 0, 300));
        }
        $text = trim((string) ($b['choices'][0]['message']['content'] ?? ''));
        if ($text === '') {
            throw new AiException('empty completion');
        }
        return ['text' => $text, 'tokens_in' => (int) ($b['usage']['prompt_tokens'] ?? 0), 'tokens_out' => (int) ($b['usage']['completion_tokens'] ?? 0)];
    }
}
