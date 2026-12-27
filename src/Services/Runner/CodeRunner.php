<?php
declare(strict_types=1);

namespace App\Services\Runner;

/**
 * Executes ONE program run inside an external sandbox (never on this server).
 * @phpstan-type RunResult array{stdout:string, stderr:string, exit_code:int, compile_error:string, timed_out:bool}
 */
interface CodeRunner
{
    /** @return array{stdout:string, stderr:string, exit_code:int, compile_error:string, timed_out:bool} */
    public function run(string $language, string $code, string $stdin, int $timeoutMs): array;
}
