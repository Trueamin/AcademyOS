<?php
declare(strict_types=1);
// Config-only browser installer. All secrets are read from private config.php.
ini_set('display_errors','0');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8');
$result=null; $message=''; $ready=false; $installed=false; $base='';
try {
    if (PHP_VERSION_ID < 80200 || !extension_loaded('mbstring')) {
        throw new RuntimeException('PHP 8.2 یا بالاتر و افزونه mbstring را فعال کنید.');
    }
    require dirname(__DIR__,2).'/src/bootstrap.php';
    $setup=\App\Core\Config::get('setup');
    $installed=\App\Core\Config::installed() && !is_file(APP_ROOT.'/storage/setup.pending');
    $key=is_array($setup)?($setup['web_setup_key']??''):'';
    $ready=is_string($key)&&strlen($key)>=24&&strlen($key)<=128;
    $base=(string)\App\Core\Config::get('base_url','');
    if (!preg_match('~^https://[A-Za-z0-9.\-]+(?::[0-9]{1,5})?(?:/[A-Za-z0-9_./-]*)?$~D',$base)) $base='';
    if (!\App\Install\ConfigInstaller::https()) {
        http_response_code(403);
        $ready=false;
        $message='برای نصب، آدرس را با HTTPS باز کنید. SSL معتبر لازم است.';
    } elseif ($installed) {
        $message='پروژه نصب شده است. نصب مجدد از این صفحه غیرفعال است.';
    } elseif (!$ready) {
        $message='ابتدا اطلاعات فایل config/config.php و web_setup_key (رمز تصادفی جداگانه با ۲۴ تا ۱۲۸ نویسه) را تکمیل کنید.';
    } elseif (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
        $input=$_POST['setup_key']??null;
        if (!is_string($input) || strlen($input)>128 || !hash_equals($key,$input)) {
            http_response_code(403);
            $message='رمز نصب صحیح نیست.';
        } else {
            // No client-provided database, bot token, username or other settings are ever used.
            ob_start();
            try {$result=\App\Install\ConfigInstaller::run($input);}
            finally {$output=ob_get_clean();}
            if ($result===0) {
                $installed=true;
                $ready=false;
                $message='نصب با موفقیت انجام شد. فرم نصب غیرفعال شد.';
            } else {
                if (http_response_code()===200) http_response_code(400);
                $message='نصب کامل نشد. مرحلهٔ اعلام‌شده را بررسی کنید و دوباره تلاش کنید.';
            }
        }
    } elseif (($_SERVER['REQUEST_METHOD']??'GET')!=='GET') {
        http_response_code(405); $ready=false; $message='درخواست نامعتبر است.';
    }
} catch (Throwable) {
    http_response_code(500); $ready=false; $message=PHP_VERSION_ID<80200 || !extension_loaded('mbstring') ? 'نسخه PHP باید ۸.۲ یا بالاتر باشد و mbstring باید فعال باشد.' : 'فایل config/config.php یا پیش‌نیازهای هاست را بررسی کنید.';
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>AcademyOS | نصب آکادمی</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#111827;color:#f3f4f6;font-family:Tahoma,Arial,sans-serif;line-height:1.9}.wrap{max-width:680px;margin:6vh auto;padding:24px}.card{background:#1d2939;border:1px solid #354256;border-radius:16px;padding:24px}h1{font-size:24px;margin-top:0}p{color:#d1d5db}label{display:block;margin:16px 0 6px}input{width:100%;padding:14px;border:1px solid #667085;border-radius:8px;background:#111827;color:white;font-size:16px}button,a.btn{display:inline-block;margin-top:18px;border:0;border-radius:8px;background:#36c18b;color:#10271e;padding:12px 20px;font:bold 15px Tahoma;cursor:pointer;text-decoration:none}pre{white-space:pre-wrap;overflow-wrap:anywhere;direction:ltr;text-align:left;background:#101828;padding:14px;border-radius:8px;color:#d0f0d7;font:14px/1.6 monospace}.notice{padding:10px 14px;border-right:3px solid #36c18b;background:#182532}.error{border-color:#f59e0b}
body{background:#070b10;color:#d3e6f5}.card{background:#0e1620;border-color:#27405a;border-radius:10px}.ta-mark{display:flex;align-items:center;gap:12px;color:#39ff88;font:700 19px monospace;border-bottom:1px solid #27405a;margin-bottom:18px;padding-bottom:15px}.notice{background:#0b121a;border-color:#39ff88}.error{border-color:#ffb454}input,pre{background:#070b10;border-color:#27405a}button,a.btn{background:#39ff88;color:#070b10}code{color:#00d4ff}@media(max-width:500px){.wrap{padding:10px}.card{padding:17px}h1{font-size:20px}}
</style></head>
<body><main class="wrap"><section class="card">
<span class="ta-mark" dir="ltr"><svg class="ta-bat" aria-hidden="true" viewBox="0 0 120 52" width="46" height="20" fill="currentColor"><path d="M0 4 Q17 1 36 4 C32 12 41 16 53 15 L54 2 L58 9 H62 L66 2 L67 15 C79 16 88 12 84 4 Q103 1 120 4 Q100 10 101 29 Q87 23 85 36 Q70 28 60 51 Q50 28 35 36 Q33 23 19 29 Q20 10 0 4Z"/></svg><strong>AcademyOS</strong></span><h1>نصب آکادمی برنامه‌نویسی</h1>
<?php if(defined('APP_VERSION')):?><p dir="ltr" style="text-align:right;font-size:12px">v<?= $escape(APP_VERSION) ?> · PHP <?= $escape(PHP_VERSION) ?></p><?php endif;?>
<?php if (!$installed): ?><p>تنظیمات از <code dir="ltr">config/config.php</code> خوانده می‌شود. برای نصب تازه از دیتابیس خالی استفاده کنید.</p><?php endif; ?>
<?php if($message!==''):?><p class="notice <?=$result===0||$installed?'':'error'?>"><?=$escape($message)?></p><?php endif;?>
<?php if(isset($output)&&$output!==''):?><pre><?=$escape($output)?></pre><?php endif;?>
<?php if($installed):?>
<?php if($result===0):?><p>در cPanel بخش Cron Jobs، زمان‌بندی را «هر ۵ دقیقه» قرار دهید و فرمان نمایش‌داده‌شده پس از پنج فیلد زمان‌بندی را وارد کنید. مسیر PHP CLI را با نسخهٔ PHP هاست تطبیق دهید.</p><?php endif;?>
<?php if($base!==''):?><a class="btn" href="<?=$escape(rtrim($base,'/').'/admin/')?>">ورود به پنل مدیریت</a><?php endif;?>
<?php elseif($ready):?>
<form method="post">
<label for="setup_key">رمز یک‌بارمصرف نصب (web_setup_key)</label>
<input id="setup_key" name="setup_key" type="password" dir="ltr" required maxlength="128" minlength="24" autocomplete="off">
<button type="submit">شروع نصب</button>
</form>
<p>کلید نصب به‌همراه اطلاعات اولیهٔ مالک و توکن بات پس از نصب موفق از فایل تنظیمات حذف می‌شود. نصب ممکن است چند لحظه طول بکشد.</p>
<?php endif;?>
<p dir="ltr" style="text-align:center;font:12px monospace;opacity:.7;margin-top:20px;margin-bottom:0">AcademyOS · built by Trueamin</p>
</section></main></body></html>
