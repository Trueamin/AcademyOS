<?php
declare(strict_types=1);

namespace App\Services\Runner;

use App\Services\Ai\AiException;
use App\Services\Ai\Http;

/** Piston API v2 (self-hosted https://github.com/engineer-man/piston or any compatible endpoint). */
final class PistonRunner implements CodeRunner
{
    private const LANG = ['python' => 'python', 'javascript' => 'javascript', 'php' => 'php', 'c' => 'c', 'cpp' => 'c++', 'java' => 'java', 'bash' => 'bash', 'sql' => 'sqlite3'];

    public function __construct(private string $baseUrl, private string $apiKey = '')
    {
    }

    public function run(string $language, string $code, string $stdin, int $timeoutMs): array
    {
        if (!isset(self::LANG[$language])) {
            throw new RunnerException("زبان «$language» پشتیبانی نمی‌شود.");
        }
        $headers = $this->apiKey !== '' ? ['Authorization: ' . $this->apiKey] : [];
        try {
            $res = Http::json('POST', rtrim($this->baseUrl, '/') . '/api/v2/execute', $headers, [
                'language' => self::LANG[$language], 'version' => '*',
                'files' => [['content' => $code]], 'stdin' => $stdin,
                'run_timeout' => $timeoutMs, 'compile_timeout' => 10000, 'run_memory_limit' => 256 * 1024 * 1024,
            ], (int) ceil($timeoutMs / 1000) + 25);
        } catch (AiException $e) {
            throw new RunnerException($e->getMessage());
        }
        $b = $res['body'];
        if ($res['status'] !== 200 || !is_array($b) || !isset($b['run'])) {
            throw new RunnerException('http ' . $res['status'] . ': ' . substr((string) ($b['message'] ?? $res['raw']), 0, 200));
        }
        $compileErr = '';
        if (isset($b['compile']) && (int) ($b['compile']['code'] ?? 0) !== 0) {
            $compileErr = (string) ($b['compile']['stderr'] ?: $b['compile']['output'] ?? 'compile error');
        }
        $run = $b['run'];
        return [
            'stdout' => (string) ($run['stdout'] ?? ''), 'stderr' => (string) ($run['stderr'] ?? ''),
            'exit_code' => (int) ($run['code'] ?? 0), 'compile_error' => $compileErr,
            'timed_out' => in_array($run['signal'] ?? '', ['SIGKILL', 'SIGTERM'], true) && (int) ($run['code'] ?? 0) !== 0 && $compileErr === '',
        ];
    }
}
