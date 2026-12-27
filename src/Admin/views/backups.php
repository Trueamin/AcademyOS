<?php use App\Core\Security; ?>
<div class="page-h"><h1>📦 پشتیبان‌گیری</h1><form method="post"><?= Security::csrfField() ?><input type="hidden" name="do" value="create"><button class="btn primary">ساخت بکاپ جدید</button></form></div>
<div class="box"><div class="box-b"><p>خروجی شامل داده‌های حساس و کلیدهای رمزشده است. خارج از وب در مکان امن نگهداری کنید. بازیابی فقط از CLI و با همان app_key؛ نشست‌ها بازیابی نمی‌شوند.</p>
<form method="post"><?= Security::csrfField() ?><input type="hidden" name="do" value="settings"><label>تعداد نسخه‌ها <input type="number" name="keep" min="1" max="90" value="<?= (int)$keep ?>" required></label> <label><input type="checkbox" name="enabled" value="1" <?= $enabled?'checked':'' ?>> بکاپ روزانه</label> <button class="btn">ذخیره تنظیمات</button></form></div></div>
<div class="box"><div class="box-h">نسخه‌های موجود</div><div class="box-b flush"><table class="tbl"><thead><tr><th>فایل</th><th>حجم بایت</th><th>تاریخ</th><th>دانلود امن</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td dir="ltr"><?= e($r['filename']) ?></td><td><?= (int)$r['size_bytes'] ?></td><td><?= e($r['created_at']) ?></td><td><form method="post"><?= Security::csrfField() ?><input type="hidden" name="do" value="download"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn sm">دانلود</button></form></td></tr><?php endforeach;?></tbody></table></div></div>
<div class="box"><div class="box-h">ارسال به تلگرام مالک</div><div class="box-b">
<?php if (\App\Core\Settings::get('backup_delivery')): ?>
<form method="post"><?= Security::csrfField() ?><button class="btn" name="do" value="disable_delivery">قطع ارسال</button> <button class="btn" name="do" value="send_backup">ساخت و ارسال نسخهٔ جدید</button></form>
<?php endif; ?>
<?php if (isset($_SESSION['backup_check'])): ?>
<form method="post"><?= Security::csrfField() ?><label>کد پنج‌دقیقه‌ای <input name="code" required></label>
<label>رمز مستقل فایل با حداقل ۱۶ نویسه <input type="password" autocomplete="new-password" name="archive_password" minlength="16" required></label>
<p>رمز را جداگانه نگه دارید. برای بازیابی ابتدا فایل داخلی را استخراج کنید.</p>
<label><input required type="checkbox" name="consent" value="1"> تأیید می‌کنم شناسهٔ تلگرام من به <?= (int)$_SESSION['backup_check'][1] ?> تغییر کند و نسخه‌های روزانهٔ رمزگذاری‌شده تا سقف ۲۰ مگابایت به این گفت‌وگوی خصوصی ارسال شوند.</label>
<button class="btn" name="do" value="enable_delivery">فعال‌سازی</button></form>
<?php else: ?>
<form method="post"><?= Security::csrfField() ?><label>شناسه عددی تلگرام خودتان <input name="chat" required></label>
<label>رمز حساب مالک <input type="password" name="password" autocomplete="current-password" required></label>
<button class="btn" name="do" value="challenge">دریافت کد تأیید</button></form>
<?php endif; ?></div></div>
