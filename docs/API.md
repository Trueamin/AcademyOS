# قراردادهای ربات و API شخصی

## دسترسی شخصی نسخه ۱
پس از ثبت‌نام، در چت خصوصی /api را بفرستید. با انتخاب پروفایل، پیشرفت یا هر دو، یک توکن ۳۰ روزه دریافت می‌کنید. هر حساب تا پنج توکن فعال دارد. فقط هش SHA-256 ذخیره می‌شود. توکن یک بار برای شما ارسال می‌شود. آن را در مخزن امن نگه دارید، پیام را حذف کنید و در صورت نیاز از همان منو لغو کنید.

درخواست GET فقط روی HTTPS با هدر Authorization از نوع Bearer ارسال شود. توکن را در URL، لاگ یا کد سمت مرورگر قرار ندهید. وب‌سرور باید هدر Authorization را به PHP منتقل کند.

    curl -H "Authorization: Bearer $ACADEMY_TOKEN" "https://example.org/api/v1/?resource=me"

- me نام نمایشی، زبان و سطح مهارت را برمی‌گرداند و پیش‌فرض است.
- progress شامل xp، streak_current و completed_lessons است.
- پاسخ موفق JSON در فیلد data است. شناسه از توکن تعیین می‌شود. پارامتر اضافه یا منبع نامعتبر 400، توکن نامعتبر، منقضی یا حساب مسدود 401، دسترسی ناکافی 403، متد غیرمجاز 405، عبور از ۳۰ درخواست برای هر توکن یا ۱۲۰ درخواست برای هر IP در ۶۰ ثانیه 429 و توقف سرویس 503 برمی‌گرداند.
- هنگام استفاده از پراکسی، IP معتبر را در وب‌سرور تنظیم کنید. بازیابی نسخهٔ پشتیبان همهٔ توکن‌ها را لغو می‌کند.

## مسیرهای دیگر

| مسیر | متد | مجوز |
|---|---|---|
| /webhook.php | POST JSON | X-Telegram-Bot-Api-Secret-Token |
| /pay/callback.php?Authority=…&Status=OK | GET | verify سمت سرور و authority ذخیره‌شده |
| /admin/index.php?p=login | GET/POST فرم | CSRF، رمز، کد TOTP در صورت فعال بودن |
| /admin/index.php?p=… | GET صفحات / POST عملیات | نشست معتبر، RBAC، CSRF برای POST |
| /admin/index.php?p=shop&tab=transactions&a=csv | GET | owner/admin |
| /admin/index.php?p=reports&a=csv | GET | owner/admin |
| /admin/index.php?p=backups | POST do=download, id و _csrf | فقط owner |

توکن ربات و پذیرنده از settings رمزشده خوانده می‌شوند؛ کوکی HttpOnly و SameSite=Strict و در HTTPS Secure. CSV با محافظت فرمول spreadsheet و UTF-8 BOM. چاپ از Print مرورگر.

## ربات
Kb::btn: prefix:action:arg، حداکثر ۶۴ بایت. کاربر از from.id شناسایی می‌شود؛ user_id دریافتی از callback برای مالکیت خرید اعتماد نمی‌شود.

| ماژول | دستورها / callback |
|---|---|
| m / s / pl | /start, /menu, /help و تعیین سطح |
| pa / ls / pr | مسیرها، درس‌ها، پروفایل |
| ai / pc / rv / ch / gm / pj | جزئیات ماژول‌ها در docs/ARCHITECTURE.md |
| sh | /shop و /language؛ sh:home؛ sh:list:plan:PAGE؛ sh:list:path:PAGE؛ sh:item:plan:ID؛ sh:item:path:ID؛ sh:top؛ sh:coupon:KEY؛ sh:pay:wallet:KEY؛ sh:pay:zarinpal:KEY؛ sh:hist:PAGE؛ sh:check:TXID؛ sh:lang:fa یا en |

stateهای shop_amount/shop_order/shop_coupon. order_key تصادفی ۳۲ نویسه‌ای متعلق به کاربر. از Shop::purchase / verify / grant / refund / expire استفاده کنید نه SQL مستقیم. مبلغ ذخیره‌شده تومان؛ درخواست و verify درگاه ریال.

## داده‌ها
plans, subscriptions, user_path_access: پلن و دسترسی. coupons, transactions, wallet_tx: رزرو سقف و دفتر وجه. user_activity: کلید user_id,day برای retention. admin_sessions: هش توکن نشست. settings: admin_totp_ID و zarinpal_merchant با is_secret=1. backups: فهرست محلی. broadcasts/broadcast_queue: صف. DDL در database/schema.sql و ارتقا با cli/academy.php migrate.

مرجع سازنده برای request v4 و StartPay: https://github.com/ZarinPal-Lab/Zarinpal-RestAPI-Sample-php/blob/master/Request.php . اتصال و واحد پول را قبل از راه‌اندازی حقیقی در حساب پذیرنده بررسی کنید؛ تنها fake gateway تست شده است.
