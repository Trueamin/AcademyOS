<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Turns a lesson's JSON blocks into Telegram-sized pages (≤ ~3000 chars each).
 *
 * Block types: text, code (+explain lines), tip, warning, image, video, link
 */
final class LessonRenderer
{
    private const PAGE_LIMIT = 2800;

    public static function renderBlock(array $b): string
    {
        $type = (string) ($b['type'] ?? 'text');
        switch ($type) {
            case 'text':
                return Fmt::md((string) ($b['body'] ?? ''));
            case 'code':
                $out = '';
                if (!empty($b['title'])) {
                    $out .= '<b>' . Fmt::esc((string) $b['title']) . "</b>\n";
                }
                $out .= Fmt::code((string) ($b['code'] ?? ''), (string) ($b['lang'] ?? ''));
                $explain = array_values(array_filter(array_map('trim', (array) ($b['explain'] ?? [])), 'strlen'));
                if ($explain) {
                    $out .= \App\Bot\I18n::get('ui470');
                    foreach ($explain as $i => $line) {
                        $out .= "\n" . fa_num($i + 1) . '. ' . Fmt::md($line);
                    }
                }
                return $out;
            case 'tip':
                return \App\Bot\I18n::get('ui471') . "\n" . Fmt::md((string) ($b['body'] ?? ''));
            case 'warning':
                return \App\Bot\I18n::get('ui472') . "\n" . Fmt::md((string) ($b['body'] ?? ''));
            case 'image':
                return '🖼 ' . Fmt::link((string) ($b['url'] ?? ''), (string) ($b['caption'] ?? \App\Bot\I18n::get('ui473')));
            case 'video':
                return '🎬 ' . Fmt::link((string) ($b['url'] ?? ''), (string) ($b['title'] ?? \App\Bot\I18n::get('ui474')));
            case 'link':
                return '🔗 ' . Fmt::link((string) ($b['url'] ?? ''), (string) ($b['title'] ?? \App\Bot\I18n::get('ui475')));
        }
        return '';
    }

    /** @return string[] */
    public static function pages(?string $blocksJson): array
    {
        $blocks = json_dec($blocksJson, []);
        $pages = [];
        $cur = '';
        foreach ($blocks as $b) {
            if (!is_array($b)) {
                continue;
            }
            $html = trim(self::renderBlock($b));
            if ($html === '') {
                continue;
            }
            if ($cur !== '' && mb_strlen($cur) + mb_strlen($html) > self::PAGE_LIMIT) {
                $pages[] = $cur;
                $cur = '';
            }
            $cur .= ($cur === '' ? '' : "\n\n") . $html;
        }
        if ($cur !== '') {
            $pages[] = $cur;
        }
        return $pages ?: [\App\Bot\I18n::get('ui476')];
    }
}
