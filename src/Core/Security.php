<?php
declare(strict_types=1);

namespace App\Core;

final class Security
{
    /* ---------------- CSRF (admin panel) ---------------- */

    public static function csrfToken(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function csrfField(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(self::csrfToken()) . '">';
    }

    public static function csrfValid(?string $token): bool
    {
        return is_string($token) && !empty($_SESSION['_csrf']) && hash_equals($_SESSION['_csrf'], $token);
    }

    /* ---------------- Encryption of secrets (API keys, bot token) ---------------- */

    private static function key(): string
    {
        $k = (string) Config::get('app_key', '');
        if ($k === '') {
            throw new \RuntimeException('app_key is not configured');
        }
        return hash('sha256', $k, true);
    }

    /** AES-256-GCM, output: base64(iv|tag|cipher) with "enc:" prefix. */
    public static function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $c = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        return 'enc:' . base64_encode($iv . $tag . $c);
    }

    public static function decrypt(string $stored): string
    {
        if (!str_starts_with($stored, 'enc:')) {
            return $stored;
        }
        $raw = base64_decode(substr($stored, 4), true);
        if ($raw === false || strlen($raw) < 29) {
            return '';
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? '' : $plain;
    }

    public static function mask(string $secret): string
    {
        $n = strlen($secret);
        return $n <= 8 ? str_repeat('•', $n) : substr($secret, 0, 4) . str_repeat('•', 8) . substr($secret, -4);
    }

    /* ---------------- Rate limiting (fixed window, atomic) ---------------- */

    /** Returns true when the action is allowed. */
    public static function rateLimit(string $key, int $max, int $windowSec): bool
    {
        $now = time();
        $key = substr($key, 0, 120);
        DB::q(
            'INSERT INTO rate_limits (`key`, hits, window_start) VALUES (?, 1, ?)
             ON DUPLICATE KEY UPDATE
               hits = IF(window_start <= ?, 1, hits + 1),
               window_start = IF(window_start <= ?, ?, window_start)',
            [$key, $now, $now - $windowSec, $now - $windowSec, $now]
        );
        return (int) DB::val('SELECT hits FROM rate_limits WHERE `key` = ?', [$key]) <= $max;
    }

    public static function rateReset(string $key): void
    {
        DB::exec('DELETE FROM rate_limits WHERE `key` = ?', [$key]);
    }

    /* ---------------- Input helpers ---------------- */

    public static function cleanText(string $s, int $max = 1000): string
    {
        $s = str_replace("\0", '', $s);
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
        return mb_substr(trim($s), 0, $max);
    }

    public static function randomToken(int $bytes = 24): string
    {
        return bin2hex(random_bytes($bytes));
    }
}
