<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/src/bootstrap.php';
use App\Services\Shop;
use App\Core\Security;
header('Content-Type: text/html; charset=utf-8');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; base-uri 'none'");
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$message='درخواست پرداخت نامعتبر یا لغو شد؛ وجهی در آکادمی ثبت نشده است.';
try {
    $a=$_GET['Authority']??null;
    if (is_string($a) && ($_GET['Status']??null)==='OK' && Security::rateLimit('pay:'.hash('sha256',$a),12,60)) {
        $r=Shop::verify($a);
        $message='پرداخت با موفقیت تأیید شد. شماره پیگیری: '.$r['ref_id'].' — به ربات بازگردید.';
    }
} catch (DomainException $e) { $message=$e->getMessage(); http_response_code(409); }
echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>نتیجه پرداخت</title><h1>'.e($message).'</h1></html>';
