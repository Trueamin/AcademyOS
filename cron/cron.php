<?php
declare(strict_types=1);

/**
 * Scheduled tasks.  Add to crontab (every 5 minutes is plenty):
 *     *​/5 * * * *  php /path/to/academy/cron/cron.php
 * or on cPanel:   php -q /home/USER/academy/cron/cron.php
 *
 * Each task is registered in $tasks below as  name => [minimum interval in seconds, callable].
 * Part 2 adds: review reminders, mission reset.   Part 3 adds: backups, subscription expiry/reminders.
 */

if (PHP_SAPI !== 'cli' && !defined('APP_ROOT')) {
    http_response_code(403);
    exit('CLI only');
}
if (!defined('APP_ROOT')) {
    require dirname(__DIR__) . '/src/bootstrap.php';
}

use App\Core\DB;
use App\Core\Log;

$tasks = [
    'cleanup' => [3600, function (): string {
        $a = DB::exec('DELETE FROM processed_updates WHERE created_at < (NOW() - INTERVAL 2 DAY)');
        $b = DB::exec('DELETE FROM rate_limits WHERE window_start < ?', [time() - 86400]);
        $c = DB::exec("DELETE FROM logs WHERE level IN ('debug','info') AND created_at < (NOW() - INTERVAL 14 DAY)");
        $d = DB::exec('DELETE FROM logs WHERE created_at < (NOW() - INTERVAL 90 DAY)');
        foreach (glob(APP_ROOT . '/storage/logs/app-*.log') ?: [] as $f) {
            if (filemtime($f) < time() - 30 * 86400) {
                @unlink($f);
            }
        }
        return "updates=$a rate=$b logs=" . ($c + $d);
    }],
];
// Hook for later parts: config/cron_tasks.php may return additional tasks.
if (is_file(APP_ROOT . '/config/cron_tasks.php')) {
    $tasks += (array) require APP_ROOT . '/config/cron_tasks.php';
}

// All cron jobs share one lock; overlapping invocations cannot send duplicates.
if ((int)DB::val("SELECT GET_LOCK('academy_cron',0)")!==1) exit("cron already running\n");
try {
foreach ($tasks as $name => [$interval, $fn]) {
    $last = DB::val("SELECT UNIX_TIMESTAMP(started_at) FROM cron_runs WHERE task = ? ORDER BY id DESC LIMIT 1", [$name]);
    if ($last && time() - (int) $last < $interval) {
        continue;
    }
    $started = now();
    try {
        $msg = (string) $fn();
        DB::insert('cron_runs', ['task' => $name, 'status' => 'ok', 'message' => str_cut($msg, 480), 'started_at' => $started, 'finished_at' => now()]);
        echo "[ok] $name: $msg\n";
    } catch (\Throwable $e) {
        Log::error("Cron task $name failed: " . $e->getMessage(), [], 'cron');
        DB::insert('cron_runs', ['task' => $name, 'status' => 'error', 'message' => str_cut($e->getMessage(), 480), 'started_at' => $started, 'finished_at' => now()]);
        echo "[error] $name: " . $e->getMessage() . "\n";
    }
}
} finally { DB::val("SELECT RELEASE_LOCK('academy_cron')"); }
DB::exec('DELETE FROM cron_runs WHERE id < (SELECT m FROM (SELECT MAX(id) - 500 AS m FROM cron_runs) t)');
