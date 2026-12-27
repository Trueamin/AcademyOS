<?php
declare(strict_types=1);
namespace App\Bot;

final class I18n
{
    private static string $lang='fa';
    public static function select(array $user): void
    {
        self::$lang=self::language($user);
    }
    private static function language(array $user): string
    {
        return preg_match('/^en(?:[-_]|$)/i',(string)($user['language_code']??''))?'en':'fa';
    }
    public static function english(): bool {return self::$lang==='en';}
    public static function get(string $key,mixed ...$args): string
    {
        return self::t(['language_code'=>self::$lang],$key,...$args);
    }
    public static function t(array $user,string $key,mixed ...$args): string
    {
        static $dict=[];
        $lang=self::language($user);
        $dict['fa']??=require __DIR__.'/lang/fa.php';
        $dict[$lang]??=require __DIR__.'/lang/'.$lang.'.php';
        $v=$dict[$lang][$key]??$dict['fa'][$key]??$key;
        return $args?sprintf($v,...$args):$v;
    }
    /** Map only fixed option labels, never arbitrary course or user text. */
    public static function labels(array $labels): array
    {
        if (!self::english()) return $labels;
        static $map=[];
        if (!$map) foreach(range(428,465) as $n) $map[self::t([], 'ui'.$n)]=self::get('ui'.$n);
        array_walk_recursive($labels,static function(&$v)use($map){$v=$map[$v]??$v;});
        return $labels;
    }
}
