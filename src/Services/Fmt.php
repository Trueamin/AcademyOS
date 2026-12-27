<?php
declare(strict_types=1);

namespace App\Services;

/** Telegram-HTML formatting helpers. All user/admin text is escaped first. */
final class Fmt
{
    public static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Mini markup for content authors:  **bold**  __italic__  `code`
     * Everything else is escaped, so authors can never inject HTML.
     */
    public static function md(string $s): string
    {
        $s = self::esc($s);
        $s = preg_replace('/`([^`\n]+)`/u', '<code>$1</code>', $s) ?? $s;
        $s = preg_replace('/\*\*(.+?)\*\*/su', '<b>$1</b>', $s) ?? $s;
        $s = preg_replace('/__(.+?)__/su', '<i>$1</i>', $s) ?? $s;
        return $s;
    }

    public static function code(string $code, string $lang = ''): string
    {
        $lang = preg_match('/^[a-z0-9+#\-]{1,20}$/i', $lang) ? strtolower($lang) : '';
        $cls = $lang !== '' ? ' class="language-' . $lang . '"' : '';
        return '<pre><code' . $cls . '>' . self::esc(rtrim($code)) . '</code></pre>';
    }

    public static function link(string $url, string $text): string
    {
        if (!preg_match('~^https?://~i', $url)) {
            return self::esc($text);
        }
        return '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . self::esc($text) . '</a>';
    }

    public static function levelLabel(string $level): string
    {
        return ['beginner' => \App\Bot\I18n::get('ui446'), 'intermediate' => \App\Bot\I18n::get('ui447'), 'advanced' => \App\Bot\I18n::get('ui448')][$level] ?? $level;
    }
}
