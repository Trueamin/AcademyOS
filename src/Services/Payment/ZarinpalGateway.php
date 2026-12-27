<?php
declare(strict_types=1);
namespace App\Services\Payment;

use App\Core\Config;
use App\Core\Settings;

final class ZarinpalGateway implements PaymentGateway
{
    public static function configured(): bool
    {
        return Settings::bool('payment_enabled') && preg_match('/^[a-f0-9-]{36}$/i', (string)Settings::get('zarinpal_merchant','')) === 1;
    }
    private function call(string $action, array $fields): array
    {
        if (!preg_match('/^[a-f0-9-]{36}$/i',(string)Settings::get('zarinpal_merchant',''))) { throw new \DomainException(\App\Bot\I18n::get('ui513')); }
        // Overrides are trusted deployment config only (for the local test double).
        $base = rtrim((string)Config::get('payment.api_base','https://api.zarinpal.com/pg/v4/payment'),'/');
        $ch = curl_init("$base/$action.json");
        curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode(['merchant_id'=>Settings::get('zarinpal_merchant')]+$fields,JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS]);
        $raw=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE); unset($ch);
        $r=is_string($raw)?json_decode($raw,true):null;
        if ($status!==200 || !is_array($r) || !is_array($r['data']??null)) { throw new \DomainException(\App\Bot\I18n::get('ui514')); }
        return $r['data'];
    }
    public function request(int $amount, string $callback, string $description): string
    {
        if (!self::configured()) throw new \DomainException(\App\Bot\I18n::get('ui515'));
        if (!str_starts_with($callback,'https://') && !Config::get('payment.api_base')) throw new \DomainException(\App\Bot\I18n::get('ui516'));
        $r=$this->call('request',['amount'=>$amount*10,'currency'=>'IRR','callback_url'=>$callback,'description'=>$description]);
        if ((int)($r['code']??0)!==100 || !preg_match('/^[A-Za-z0-9_-]{10,100}$/',(string)($r['authority']??''))) { throw new \DomainException(\App\Bot\I18n::get('ui517')); }
        return $r['authority'];
    }
    public function paymentUrl(string $authority): string
    {
        return rtrim((string)Config::get('payment.start_base','https://www.zarinpal.com/pg/StartPay'),'/').'/'.rawurlencode($authority);
    }
    public function verify(int $amount, string $authority): string
    {
        $r=$this->call('verify',['amount'=>$amount*10,'authority'=>$authority]);
        if (!in_array((int)($r['code']??0),[100,101],true) || !preg_match('/^[0-9]{1,100}$/',(string)($r['ref_id']??''))) { throw new \DomainException(\App\Bot\I18n::get('ui518')); }
        return (string)$r['ref_id'];
    }
}
