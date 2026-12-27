<?php
declare(strict_types=1);

/**
 * Telegram webhook endpoint.
 * Security: the request must carry the secret token that was registered with setWebhook
 * (X-Telegram-Bot-Api-Secret-Token) — anything else is rejected with 403.
 */

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Bot\Kernel;
use App\Bot\Telegram;
use App\Core\Settings;

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {http_response_code(405);exit('POST required');}

if (!\App\Core\Config::installed()) {
    http_response_code(503);
    exit('not installed');
}

$expected = (string) Settings::get('webhook_secret', '');
$given = (string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '');
if ($expected === '' || !hash_equals($expected, $given)) {
    http_response_code(403);
    exit('forbidden');
}

$raw = file_get_contents('php://input',false,null,0,1000001);
if (strlen((string) $raw) > 1_000_000) {
    http_response_code(413);
    exit;
}
$update = json_decode((string) $raw, true);
if (!is_array($update) || !is_int($update['update_id']??null) || $update['update_id']<=0) {
    http_response_code(400);
    exit('bad request');
}

foreach (['message','callback_query','my_chat_member'] as $k) if (isset($update[$k])&&!is_array($update[$k])) {http_response_code(400);exit('bad update');}
$cb=$update['callback_query']??null;
$msg=$cb['message']??$update['message']??null;
$from=$cb['from']??$msg['from']??null;
if ($msg!==null && (!is_array($msg)||!is_array($msg['chat']??null)||!is_array($from)||!is_int($from['id']??null)||!is_int($msg['chat']['id']??null)|| (isset($msg['text'])&&!is_string($msg['text'])))) {http_response_code(400);exit('bad message');}
if ($cb!==null && (!is_string($cb['id']??null)||!is_string($cb['data']??null)||strlen($cb['data'])>64)) {http_response_code(400);exit('bad callback');}
// Acknowledge immediately, then process (Telegram retries slow webhooks).
ignore_user_abort(true);
set_time_limit(25);
echo 'ok';
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else {
    header('Connection: close');
    header('Content-Length: 2');
    @ob_end_flush();
    flush();
}

(new Kernel(Telegram::fromSettings()))->handle($update);
