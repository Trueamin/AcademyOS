<?php
declare(strict_types=1);
namespace App\Install;

/** Registers only this application's job, preserving all other crontab entries. */
final class CronInstaller
{
    public static function line(?string $phpCli = null): string
    {
        return '*/5 * * * * ' . escapeshellarg($phpCli ?? PHP_BINARY) . ' ' .
            escapeshellarg(APP_ROOT . '/cron/cron.php') . ' >> ' .
            escapeshellarg(APP_ROOT . '/storage/logs/cron.log') . ' 2>&1';
    }

    private static function run(array $cmd, string $input = ''): array
    {
        $p = @proc_open($cmd, [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
        if (!is_resource($p)) return [1,'','Cannot execute crontab'];
        if ($input !== '') fwrite($pipes[0], $input);
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
        return [proc_close($p), $out, $err];
    }

    public static function register(): bool
    {
        if (!function_exists('proc_open') || preg_match('/[%\r\n]/', self::line())) return false;
        try {
            // Use an explicit C locale to recognize the normal empty-table result.
            putenv('LC_ALL=C');
            [$code,$current,$err] = self::run(['crontab','-l']);
            if ($code !== 0 && !($code === 1 && trim($current) === '' && preg_match('/^no crontab for [^\r\n]+$/m', $err))) return false;
            foreach (explode("\n",$current) as $line) {
                if (!str_starts_with(ltrim($line),'#') && str_contains($line, APP_ROOT . '/cron/cron.php')) return true;
            }
            [$code] = self::run(['crontab','-'], rtrim($current,"\n") . ($current !== '' ? "\n" : '') . self::line() . "\n");
            return $code === 0;
        } catch (\Throwable) {return false;}
    }
}
