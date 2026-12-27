<?php
declare(strict_types=1);

namespace App\Bot;

use App\Core\Config;
use App\Core\Log;

/** Minimal Telegram Bot API client (cURL, JSON). */
final class Telegram
{
    public function __construct(private string $token)
    {
    }

    public static function fromSettings(): self
    {
        return new self((string) \App\Core\Settings::get('bot_token', ''));
    }

    public function call(string $method, array $params = []): array
    {
        $base = rtrim((string) Config::get('telegram.api_base', 'https://api.telegram.org'), '/');
        $ch = curl_init("$base/bot{$this->token}/$method");
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($params, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        unset($ch);
        if ($raw === false) {
            Log::warning("Telegram $method network error: $err", [], 'telegram');
            return ['ok' => false, 'description' => $err];
        }
        $res = json_decode((string) $raw, true);
        if (!is_array($res)) {
            return ['ok' => false, 'description' => 'invalid response'];
        }
        if (!($res['ok'] ?? false)) {
            $desc = (string) ($res['description'] ?? '');
            // harmless errors
            if (!str_contains($desc, 'message is not modified')) {
                Log::warning("Telegram $method failed: $desc", ['code' => $res['error_code'] ?? 0], 'telegram');
            }
        }
        return $res;
    }

    public function send(int|string $chat, string $text, ?array $kb = null, array $extra = []): array
    {
        $p = ['chat_id' => $chat, 'text' => $text, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true]] + $extra;
        if ($kb !== null) {
            $p['reply_markup'] = $kb;
        }
        return $this->call('sendMessage', $p);
    }

    public function edit(int|string $chat, int $msgId, string $text, ?array $kb = null): array
    {
        $p = ['chat_id' => $chat, 'message_id' => $msgId, 'text' => $text, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true]];
        if ($kb !== null) {
            $p['reply_markup'] = $kb;
        }
        return $this->call('editMessageText', $p);
    }

    public function answer(string $callbackId, string $text = '', bool $alert = false): array
    {
        return $this->call('answerCallbackQuery', ['callback_query_id' => $callbackId, 'text' => $text, 'show_alert' => $alert]);
    }

    public function setWebhook(string $url, string $secret): array
    {
        return $this->call('setWebhook', [
            'url' => $url,
            'secret_token' => $secret,
            'allowed_updates' => ['message', 'callback_query', 'my_chat_member'],
            'drop_pending_updates' => false,
            'max_connections' => 40,
        ]);
    }

    public function setCommands(array $commands): array
    {
        $result=$this->call('setMyCommands', ['commands' => $commands]);
        if (empty($result['ok'])) return $result;
        $previous=I18n::english()?'en':'fa';
        try {
            I18n::select(['language_code'=>'en']);
            return $this->call('setMyCommands',['commands'=>Kernel::allCommands(),'language_code'=>'en']);
        } finally {I18n::select(['language_code'=>$previous]);}
    }
}
