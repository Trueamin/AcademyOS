<?php
declare(strict_types=1);
// AcademyOS (by Trueamin) — نصب تازه: این فایل را با نام config.php در همین پوشه قرار دهید.
// اطلاعات را وارد کنید؛ سپس /installer/ را در مرورگر باز کنید یا php config/config.php را اجرا کنید.
// فایل تکمیل‌شده محرمانه است. فقط پوشه public باید از وب قابل دسترسی باشد.
if (basename(__FILE__) === 'config.php' && PHP_SAPI === 'cli' && !defined('APP_ROOT') && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $argv = [__FILE__, 'setup'];
    require dirname(__DIR__) . '/cli/academy.php';
    exit;
}

return [
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => '', // نام دیتابیس ساخته‌شده در هاست
        'user' => '', // کاربر دیتابیس با مجوز کامل همین دیتابیس
        'pass' => '', // رمز دیتابیس
    ],
    'base_url' => '', // https://academy.example.com — آدرس پوشه public
    'timezone' => 'Asia/Tehran',
    'debug' => false,
    'app_key' => '', // خودکار ساخته می‌شود؛ پس از نصب هرگز تغییر ندهید
    'setup' => [
        'owner_username' => 'admin',
        'owner_password' => '', // حداقل ۱۲ و حداکثر ۷۲ بایت
        'bot_token' => '', // توکن BotFather
        'web_setup_key' => '', // رمز جداگانه و تصادفی ۲۴ تا ۱۲۸ نویسه برای نصب مرورگر
        'cron_php' => '/usr/local/bin/php', // مسیر PHP CLI هاست (برای فرمان Cron)
        'install_cron' => true, // اگر crontab مجاز باشد، Cron خودکار ثبت می‌شود
    ],
];
