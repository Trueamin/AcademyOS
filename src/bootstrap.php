<?php
declare(strict_types=1);

/**
 * Application bootstrap: autoloader, config, error handling, timezone.
 * Included by every entry point (webhook, admin, cron, cli, installer).
 */

define('APP_ROOT', dirname(__DIR__));
define('APP_VERSION', '1.3.4');

if (PHP_VERSION_ID < 80200) {
    http_response_code(500);
    exit('PHP 8.2+ is required. Current: ' . PHP_VERSION);
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = APP_ROOT . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require_once __DIR__ . '/Core/functions.php';

$configFile = APP_ROOT . '/config/config.php';
if (is_file($configFile)) {
    \App\Core\Config::load(require $configFile);
}

date_default_timezone_set((string) \App\Core\Config::get('timezone', 'Asia/Tehran'));
if (!extension_loaded('mbstring')) { if (PHP_SAPI === 'cli') fwrite(STDERR, 'PHP mbstring extension is required.' . PHP_EOL); http_response_code(500); exit(1); }
mb_internal_encoding('UTF-8');

$debug = (bool) \App\Core\Config::get('debug', false);
ini_set('display_errors', $debug && PHP_SAPI === 'cli' ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', APP_ROOT . '/storage/logs/php-error.log');
error_reporting(E_ALL);

set_error_handler(static function (int $no, string $str, string $file, int $line): bool {
    if (!(error_reporting() & $no)) {
        return false;
    }
    throw new \ErrorException($str, 0, $no, $file, $line);
});

set_exception_handler(static function (\Throwable $e): void {
    \App\Core\Log::error('Uncaught: ' . $e->getMessage(), [
        'file' => $e->getFile() . ':' . $e->getLine(),
        'trace' => mb_substr($e->getTraceAsString(), 0, 1500),
    ]);
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo PHP_SAPI === 'cli' || \App\Core\Config::get('debug', false)
        ? $e->getMessage() . "\n" . $e->getTraceAsString()
        : 'Internal Server Error';
    if (PHP_SAPI === 'cli') { exit(1); }
});
