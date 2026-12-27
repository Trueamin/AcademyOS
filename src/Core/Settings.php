<?php
declare(strict_types=1);

namespace App\Core;

/** Key/value settings stored in DB. Secrets are encrypted at rest. */
final class Settings
{
    private static ?array $cache = null;

    private static function load(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            try {
                foreach (DB::all('SELECT `key`, `value`, is_secret FROM settings') as $r) {
                    self::$cache[$r['key']] = [$r['value'], (int) $r['is_secret']];
                }
            } catch (\Throwable) {
            }
        }
        return self::$cache;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::load();
        if (!isset($all[$key]) || $all[$key][0] === null) {
            return $default;
        }
        [$v, $secret] = $all[$key];
        return $secret ? Security::decrypt((string) $v) : $v;
    }

    public static function int(string $key, int $default = 0): int
    {
        return (int) self::get($key, $default);
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $v = self::get($key);
        return $v === null ? $default : in_array((string) $v, ['1', 'true', 'on', 'yes'], true);
    }

    public static function set(string $key, ?string $value, bool $secret = false): void
    {
        $stored = $value !== null && $secret && $value !== '' ? Security::encrypt($value) : $value;
        DB::upsert('settings', ['key' => $key, 'value' => $stored, 'is_secret' => $secret ? 1 : 0], ['value', 'is_secret']);
        self::$cache = null;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }
}
