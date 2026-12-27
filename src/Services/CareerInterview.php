<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DB;

final class CareerInterview
{
    // Stable IDs are persisted as xp_log.ref_id. Do not recycle old IDs.
    public const QUESTIONS = [
        [1,'گزارش خطا','کاربر می‌گوید با زدن دکمهٔ ذخیره گاهی دو سفارش ثبت می‌شود. از کجا شروع می‌کنی؟',
         ['زمان انتظار شبکه را بیشتر می‌کنم','با دوبار کلیک و شبکهٔ کند مشکل را بازسازی می‌کنم','بعد از ثبت، سفارش‌های هم‌مبلغ را حذف می‌کنم'],1,
         'با بازسازی خطا می‌توانی تعداد درخواست‌ها و شناسهٔ هر سفارش را بررسی کنی. سفارش‌های هم‌مبلغ لزوماً تکراری نیستند.'],
        [2,'طراحی داده','برای گزارش فروش، سفارش‌های بدون پرداخت هم باید دیده شوند. کدام روش مناسب است؟',
         ['از سفارش‌ها به پرداخت‌ها LEFT JOIN می‌زنم','فقط پرداخت‌های موفق را می‌شمارم','از سفارش‌ها به پرداخت‌ها INNER JOIN می‌زنم'],0,
         'با LEFT JOIN همهٔ سفارش‌ها می‌مانند. برای سفارشی که پرداخت ندارد، ستون‌های سمت پرداخت NULL می‌شوند.'],
        [3,'بازبینی کد','تابع محاسبهٔ میانگین برای فهرست خالی خطا می‌دهد. چه تغییری پیشنهاد می‌کنی؟',
         ['همهٔ خطاهای تابع را نادیده می‌گیرم','همیشه یک واحد به تعداد اعضا اضافه می‌کنم','رفتار ورودی خالی را تعریف می‌کنم و تست می‌نویسم'],2,
         'میانگین فهرست خالی تعریف نشده است. خروجی این حالت را با تیم مشخص کن و برای فهرست خالی و عادی تست بنویس.'],
        [4,'کار تیمی','تغییر همکارت با تغییر تو در یک فایل تداخل دارد. چطور ادغام می‌کنی؟',
         ['نسخهٔ خودم را جایگزین می‌کنم','هدف هر دو تغییر را بررسی می‌کنم و بعد از ادغام تست می‌گیرم','کل فایل را به نسخهٔ قبلی برمی‌گردانم'],1,
         'رفع تداخل باید رفتار مورد انتظار هر دو تغییر را حفظ کند. تست‌های مرتبط این نتیجه را قابل بررسی می‌کنند.'],
        [5,'تحویل نسخه','نسخهٔ جدید زمان پاسخ را دو برابر کرده است. گزارش‌ها اثر روی کاربران را تأیید می‌کنند و بازگشت امن است. قدم اول چیست؟',
         ['انتشار را متوقف می‌کنم و نسخهٔ پایدار را برمی‌گردانم','فقط میانگین هفتگی را بررسی می‌کنم','همین نسخه را برای همه منتشر می‌کنم'],0,
         'اول اثر مشکل را محدود کن. بعد با داده‌های پایش، علت کندی را پیدا کن و پیش از انتشار دوباره آن را بسنج.']
    ];

    public static function answered(int $uid): array
    {
        return array_map('intval', DB::col("SELECT DISTINCT ref_id FROM xp_log WHERE user_id=? AND reason='career_interview' AND ref_type='career' ORDER BY ref_id", [$uid]));
    }

    public static function grade(int $uid, int $id, int $choice): array
    {
        $q = self::QUESTIONS[$id-1] ?? null;
        if (!$q || !isset($q[3][$choice])) throw new \InvalidArgumentException();
        DB::begin();
        try {
            if (!DB::val('SELECT id FROM users WHERE id=? AND is_banned=0 FOR UPDATE', [$uid])) throw new \InvalidArgumentException();
            $correct = $choice === $q[4];
            $new = $correct && !in_array($id, self::answered($uid), true);
            if ($new) {
                Gamify::award($uid, 15, 'career_interview', 'career', $id);
                Gamify::touchStreak($uid);
                DB::insert('user_activity', ['user_id'=>$uid,'day'=>date('Y-m-d')], true);
            }
            DB::commit();
            return ['correct'=>$correct, 'bonus'=>$new ? 15 : 0, 'note'=>$q[5]];
        } finally { DB::rollback(); }
    }
}
