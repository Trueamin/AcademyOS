<?php
declare(strict_types=1);

namespace App\Core;

/** Dual logger: DB table `logs` (visible in admin panel) + daily file. Never throws. */
final class Log
{
    public static function write(string $level, string $msg, array $ctx = [], string $channel = 'app'): void
    {
        $line = sprintf("[%s] %s.%s: %s %s\n", date('Y-m-d H:i:s'), $channel, strtoupper($level), $msg, $ctx ? json_encode($ctx, JSON_UNESCAPED_UNICODE) : '');
        $dir = APP_ROOT . '/storage/logs';
        if (is_dir($dir) && is_writable($dir)) {
            @file_put_contents($dir . '/app-' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
        }
        if (in_array($level, ['warning', 'error', 'critical'], true) || Config::get('debug', false)) {
            try {
                DB::insert('logs', [
                    'channel' => $channel,
                    'level' => $level,
                    'message' => str_cut($msg, 490),
                    'context' => $ctx ? json_encode($ctx, JSON_UNESCAPED_UNICODE) : null,
                ]);
            } catch (\Throwable) {
                // logging must never break the request
            }
        }
    }

    public static function debug(string $m, array $c = [], string $ch = 'app'): void { if (Config::get('debug', false)) { self::write('debug', $m, $c, $ch); } }
    public static function info(string $m, array $c = [], string $ch = 'app'): void { self::write('info', $m, $c, $ch); }
    public static function warning(string $m, array $c = [], string $ch = 'app'): void { self::write('warning', $m, $c, $ch); }
    public static function error(string $m, array $c = [], string $ch = 'app'): void { self::write('error', $m, $c, $ch); }

    public static function audit(?int $adminId, string $action, string $entity, string|int|null $entityId = null, ?string $details = null): void
    {
        try {
            DB::insert('audit_log', [
                'admin_id' => $adminId,
                'action' => $action,
                'entity' => $entity,
                'entity_id' => $entityId !== null ? (string) $entityId : null,
                'details' => $details !== null ? str_cut($details, 2000) : null,
                'ip' => client_ip(),
            ]);
        } catch (\Throwable) {
        }
    }
}
