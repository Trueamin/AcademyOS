<?php
declare(strict_types=1);
namespace App\Core;

/** RFC 6238, HMAC-SHA1, 6 digits, 30 seconds; interoperable with authenticator apps. */
final class Totp
{
    private const ALPHABET='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    public static function secret(): string
    {
        $bits='';
        foreach (str_split(random_bytes(20)) as $c) $bits.=str_pad(decbin(ord($c)),8,'0',STR_PAD_LEFT);
        $s='';foreach(str_split($bits,5) as $b) $s.=self::ALPHABET[bindec($b)];return $s;
    }
    private static function raw(string $s): string
    {
        if (!preg_match('/^[A-Z2-7]{16,64}$/D',$s)) throw new \DomainException('Invalid TOTP secret.');
        $bits='';foreach(str_split($s) as $c) $bits.=str_pad(decbin((int)strpos(self::ALPHABET,$c)),5,'0',STR_PAD_LEFT);
        $raw='';foreach(str_split($bits,8) as $b) if(strlen($b)===8)$raw.=chr(bindec($b));return $raw;
    }
    public static function code(string $secret,int $step): string
    {
        $h=hash_hmac('sha1',pack('N2',intdiv($step,4294967296),$step%4294967296),self::raw($secret),true);
        $i=ord($h[19])&15;$n=unpack('N',substr($h,$i,4))[1]&0x7fffffff;
        return str_pad((string)($n%1000000),6,'0',STR_PAD_LEFT);
    }
    public static function match(string $secret,string $code,?int $last=null,?int $time=null): ?int
    {
        if (!preg_match('/^\d{6}$/D',$code)) return null;
        $step=intdiv($time??time(),30);
        foreach ([$step,$step-1,$step+1] as $i) if ($i>($last??-1)&&hash_equals(self::code($secret,$i),$code)) return $i;
        return null;
    }
}
