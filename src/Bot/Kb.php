<?php
declare(strict_types=1);

namespace App\Bot;

/** Inline keyboard builder. Callback data format:  module:action:arg1:arg2  (≤ 64 bytes) */
final class Kb
{
    public static function btn(string $text, string $data): array
    {
        if (strlen($data) > 64) {
            throw new \InvalidArgumentException('callback_data too long: ' . $data);
        }
        return ['text' => $text, 'callback_data' => $data];
    }

    public static function url(string $text, string $url): array
    {
        return ['text' => $text, 'url' => $url];
    }

    /** @param array<int, array<int, array>> $rows */
    public static function rows(array $rows): array
    {
        $rows = array_values(array_filter(array_map(fn($r) => array_values(array_filter($r)), $rows)));
        return ['inline_keyboard' => $rows];
    }

    public static function home(?string $text = null): array
    {
        return self::btn($text??I18n::get('ui550'), 'm:home');
    }

    /** Pagination row for list screens: ‹ prev | page | next › */
    public static function pager(string $prefix, int $page, int $pages): array
    {
        if ($pages <= 1) {
            return [];
        }
        $row = [];
        $row[] = $page > 1 ? self::btn(I18n::get('ui130'), "$prefix:" . ($page - 1)) : self::btn('·', 'noop');
        $row[] = self::btn(fa_num($page) . '/' . fa_num($pages), 'noop');
        $row[] = $page < $pages ? self::btn(I18n::get('ui131'), "$prefix:" . ($page + 1)) : self::btn('·', 'noop');
        return $row;
    }
}
