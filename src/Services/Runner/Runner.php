<?php
declare(strict_types=1);

namespace App\Services\Runner;

use App\Core\Settings;

/**
 * Facade used by the bot: picks the configured sandbox and grades a submission against a test list.
 * If no runner is configured, isConfigured() is false and the UI says so honestly (no fake "passed").
 */
final class Runner
{
    public const LANGUAGES = ['python' => 'Python', 'javascript' => 'JavaScript', 'php' => 'PHP', 'c' => 'C', 'cpp' => 'C++', 'java' => 'Java', 'bash' => 'Bash', 'sql' => 'SQL'];
    public const MAX_CODE = 8000;
    public const MAX_TESTS = 10;

    public static function isConfigured(): bool
    {
        return in_array(Settings::get('runner_provider', 'none'), ['piston', 'judge0'], true) && (string) Settings::get('runner_url', '') !== '';
    }

    public static function driver(): CodeRunner
    {
        $url = (string) Settings::get('runner_url', '');
        $key = (string) Settings::get('runner_key', '');
        return Settings::get('runner_provider') === 'judge0' ? new Judge0Runner($url, $key) : new PistonRunner($url, $key);
    }

    public static function timeoutMs(): int
    {
        return min(10000, max(1000, Settings::int('runner_timeout_ms', 3000)));
    }

    public static function normalize(string $s): string
    {
        $lines = preg_split('/\R/u', str_replace("\r", '', $s)) ?: [];
        return trim(implode("\n", array_map('rtrim', $lines)));
    }

    /** Strip ``` fences a learner may paste from chat. */
    public static function cleanCode(string $code): string
    {
        $code = trim($code);
        if (preg_match('/^```[a-zA-Z0-9+#-]*\n(.*?)\n?```$/su', $code, $m)) {
            $code = $m[1];
        }
        return $code;
    }

    /**
     * Run all tests. Never executes anything locally.
     * @param list<array{input?:string, expected:string, hidden?:bool}> $tests
     * @return array{passed:int, total:int, results:list<array>, compile_error:string, infra_error:string}
     */
    public static function grade(string $language, string $code, array $tests): array
    {
        $tests = array_slice(array_values($tests), 0, self::MAX_TESTS);
        $out = ['passed' => 0, 'total' => count($tests), 'results' => [], 'compile_error' => '', 'infra_error' => ''];
        $driver = self::driver();
        foreach ($tests as $i => $t) {
            $hidden = !empty($t['hidden']);
            try {
                $r = $driver->run($language, $code, (string) ($t['input'] ?? ''), self::timeoutMs());
            } catch (RunnerException $e) {
                $out['infra_error'] = $e->getMessage();
                break;
            }
            if ($r['compile_error'] !== '') {
                $out['compile_error'] = $r['compile_error'];
                break;
            }
            $got = self::normalize($r['stdout']);
            $exp = self::normalize((string) $t['expected']);
            $pass = !$r['timed_out'] && $r['exit_code'] === 0 && $got === $exp;
            $out['passed'] += $pass ? 1 : 0;
            $out['results'][] = [
                'n' => $i + 1, 'pass' => $pass, 'hidden' => $hidden, 'input' => (string) ($t['input'] ?? ''),
                'expected' => $exp, 'got' => $got, 'stderr' => trim($r['stderr']), 'timed_out' => $r['timed_out'],
            ];
        }
        return $out;
    }

    /** Free run (no grading) used by "▶️ اجرا" — returns the raw result. */
    public static function runOnce(string $language, string $code, string $stdin = ''): array
    {
        return self::driver()->run($language, $code, $stdin, self::timeoutMs());
    }
}
