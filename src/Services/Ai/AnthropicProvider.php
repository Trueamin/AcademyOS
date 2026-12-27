<?php
declare(strict_types=1);

namespace App\Services\Ai;

final class AnthropicProvider implements AiProvider
{
    public function __construct(private string $baseUrl, private string $apiKey, private string $model)
    {
    }

    public function chat(string $system, array $messages, int $maxTokens): array
    {
        $url = rtrim($this->baseUrl !== '' ? $this->baseUrl : 'https://api.anthropic.com', '/') . '/v1/messages';
        $res = Http::json('POST', $url, ['x-api-key: ' . $this->apiKey, 'anthropic-version: 2023-06-01'], [
            'model' => $this->model,
            'max_tokens' => $maxTokens,
            'system' => $system,
            'messages' => $messages,
        ]);
        $b = $res['body'];
        if ($res['status'] !== 200 || !is_array($b)) {
            throw new AiException('http ' . $res['status'] . ': ' . substr($b['error']['message'] ?? $res['raw'], 0, 300));
        }
        $text = '';
        foreach ((array) ($b['content'] ?? []) as $part) {
            if (($part['type'] ?? '') === 'text') {
                $text .= (string) $part['text'];
            }
        }
        $text = trim($text);
        if ($text === '') {
            throw new AiException('empty completion');
        }
        return ['text' => $text, 'tokens_in' => (int) ($b['usage']['input_tokens'] ?? 0), 'tokens_out' => (int) ($b['usage']['output_tokens'] ?? 0)];
    }
}
