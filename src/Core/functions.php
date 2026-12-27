<?php
declare(strict_types=1);

/** Global helper functions. */

function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Latin → Persian digits */
function fa_num(int|float|string|null $v): string
{
    if (\App\Bot\I18n::english()) return (string)$v;
    return strtr((string) $v, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
}

/** Persian/Arabic digits → Latin */
function en_num(string $v): string
{
    return strtr($v, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function json_dec(?string $s, mixed $default = []): mixed
{
    if ($s === null || $s === '') {
        return $default;
    }
    $v = json_decode($s, true);
    return json_last_error() === JSON_ERROR_NONE ? $v : $default;
}

function json_enc(mixed $v): string
{
    return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

function str_cut(string $s, int $len, string $end = '…'): string
{
    return mb_strlen($s) > $len ? mb_substr($s, 0, $len - 1) . $end : $s;
}

/** Text progress bar:  ▓▓▓▓░░░░░░ */
function bar(float $pct, int $width = 10): string
{
    $pct = max(0.0, min(100.0, $pct));
    $full = (int) round($pct / 100 * $width);
    return str_repeat('▓', $full) . str_repeat('░', $width - $full);
}

/** ASCII bar for the admin terminal UI: ████░░░░ */
function abar(float $pct, int $width = 20): string
{
    $pct = max(0.0, min(100.0, $pct));
    $full = (int) round($pct / 100 * $width);
    return str_repeat('█', $full) . str_repeat('░', $width - $full);
}

function client_ip(): string
{
    return preg_match('/^[0-9a-fA-F:.]{3,45}$/', $_SERVER['REMOTE_ADDR'] ?? '') ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0';
}

function base_url(string $path = ''): string
{
    $base = rtrim((string) \App\Core\Config::get('base_url', ''), '/');
    return $base . '/' . ltrim($path, '/');
}

/* ---------------- Jalali (Persian) calendar ---------------- */

function gregorian_to_jalali(int $gy, int $gm, int $gd): array
{
    $gdm = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = 355666 + (365 * $gy) + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100) + intdiv($gy2 + 399, 400) + $gd + $gdm[$gm - 1];
    $jy = -1595 + (33 * intdiv($days, 12053));
    $days %= 12053;
    $jy += 4 * intdiv($days, 1461);
    $days %= 1461;
    if ($days > 365) {
        $jy += intdiv($days - 1, 365);
        $days = ($days - 1) % 365;
    }
    if ($days < 186) {
        $jm = 1 + intdiv($days, 31);
        $jd = 1 + ($days % 31);
    } else {
        $jm = 7 + intdiv($days - 186, 30);
        $jd = 1 + (($days - 186) % 30);
    }
    return [$jy, $jm, $jd];
}

/** Format a MySQL datetime / timestamp as a Jalali string with Persian digits. */
function jdate(string|int|null $when, bool $withTime = true): string
{
    if ($when === null || $when === '' || $when === '0000-00-00 00:00:00') {
        return '—';
    }
    $ts = is_int($when) ? $when : strtotime($when);
    if (!$ts) {
        return '—';
    }
    [$jy, $jm, $jd] = gregorian_to_jalali((int) date('Y', $ts), (int) date('n', $ts), (int) date('j', $ts));
    $s = sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
    if ($withTime) {
        $s .= ' ' . date('H:i', $ts);
    }
    return fa_num($s);
}

/** "3 minutes ago" in Persian */
function time_ago(?string $when): string
{
    if (!$when) {
        return '—';
    }
    $d = time() - (int) strtotime($when);
    if ($d < 60) {
        return 'چند ثانیه پیش';
    }
    if ($d < 3600) {
        return fa_num(intdiv($d, 60)) . ' دقیقه پیش';
    }
    if ($d < 86400) {
        return fa_num(intdiv($d, 3600)) . ' ساعت پیش';
    }
    return fa_num(intdiv($d, 86400)) . ' روز پیش';
}

function time_until(?string $when): string
{
    if (!$when) {
        return '—';
    }
    $d = (int) strtotime($when) - time();
    if ($d <= 60) {
        return 'همین حالا';
    }
    if ($d < 3600) {
        return 'تا ' . fa_num(intdiv($d, 60)) . ' دقیقهٔ دیگر';
    }
    if ($d < 86400) {
        return 'تا ' . fa_num(intdiv($d, 3600)) . ' ساعت دیگر';
    }
    return 'تا ' . fa_num(intdiv($d, 86400)) . ' روز دیگر';
}

/** Multibyte-safe right padding (for aligned terminal output with Persian text). */
function mb_pad(string $s, int $width): string
{
    $s = mb_strimwidth($s, 0, $width, '…');
    return $s . str_repeat(' ', max(0, $width - mb_strwidth($s)));
}
