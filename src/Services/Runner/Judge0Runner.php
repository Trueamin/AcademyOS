<?php
declare(strict_types=1);

namespace App\Services\Runner;

use App\Services\Ai\AiException;
use App\Services\Ai\Http;

/** Judge0 CE (self-hosted) or the RapidAPI edition (key + host in the URL). */
final class Judge0Runner implements CodeRunner
{
    private const LANG = ['python' => 71, 'javascript' => 63, 'php' => 98, 'c' => 50, 'cpp' => 54, 'java' => 62, 'bash' => 46, 'sql' => 82];

    public function __construct(private string $baseUrl, private string $apiKey = '')
    {
    }

    public function run(string $language, string $code, string $stdin, int $timeoutMs): array
    {
        if (!isset(self::LANG[$language])) {
            throw new RunnerException("زبان «$language» پشتیبانی نمی‌شود.");
        }
        $headers = [];
        if ($this->apiKey !== '') {
            if (str_contains($this->baseUrl, 'rapidapi.com')) {
                $headers = ['X-RapidAPI-Key: ' . $this->apiKey, 'X-RapidAPI-Host: ' . parse_url($this->baseUrl, PHP_URL_HOST)];
            } else {
                $headers = ['X-Auth-Token: ' . $this->apiKey];
            }
        }
        try {
            $res = Http::json('POST', rtrim($this->baseUrl, '/') . '/submissions?base64_encoded=false&wait=true', $headers, [
                'source_code' => $code, 'language_id' => self::LANG[$language], 'stdin' => $stdin,
                'cpu_time_limit' => max(1, $timeoutMs / 1000), 'memory_limit' => 256000, 'enable_network' => false,
            ], (int) ceil($timeoutMs / 1000) + 25);
        } catch (AiException $e) {
            throw new RunnerException($e->getMessage());
        }
        $b = $res['body'];
        if (!in_array($res['status'], [200, 201], true) || !is_array($b) || !isset($b['status']['id'])) {
            throw new RunnerException('http ' . $res['status'] . ': ' . substr((string) ($b['error'] ?? $res['raw']), 0, 200));
        }
        $sid = (int) $b['status']['id'];
        return [
            'stdout' => (string) ($b['stdout'] ?? ''),
            'stderr' => (string) ($b['stderr'] ?? ''),
            'exit_code' => $sid === 3 ? 0 : (int) ($b['exit_code'] ?? 1),
            'compile_error' => $sid === 6 ? (string) ($b['compile_output'] ?? 'compile error') : '',
            'timed_out' => $sid === 5,
        ];
    }
}
