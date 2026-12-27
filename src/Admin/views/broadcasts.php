<?php use App\Core\Security; ?>
<div class="page-h"><h1>📣 ارسال همگانی</h1></div>
<div class="box"><div class="box-b">
<?php if (!$configured): ?><p class="flash err">توکن ربات تنظیم نشده است؛ پیام‌ها تا زمان تنظیم ارسال نمی‌شوند.</p><?php endif;?>
<form method="post"><?= Security::csrfField() ?><input type="hidden" name="do" value="enqueue"><label>مخاطبان <select name="audience"><option value="all">همهٔ کاربران مجاز</option><option value="active7">فعال ۷ روز اخیر</option><option value="subscribers">دارندگان اشتراک فعال</option></select></label><label>پیام متنی <textarea name="message" maxlength="3000" rows="5" required></textarea></label><button class="btn primary">افزودن به صف ارسال</button></form>
<p class="hint">ارسال با کرون، حداکثر ۲۰ پیام در ثانیه؛ پیام‌های ناموفق و مسدودشده ثبت می‌شوند.</p></div></div>
<div class="box"><div class="box-h">وضعیت صف</div><div class="box-b flush"><table class="tbl"><thead><tr><th>شناسه</th><th>پیام</th><th>مخاطب</th><th>کل</th><th>منتظر</th><th>در حال ارسال</th><th>ارسال</th><th>ناموفق</th><th>ردشده</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><?= (int)$r['id'] ?></td><td><?= e(str_cut($r['message'],90)) ?></td><td><?= e($r['audience']) ?></td><?php foreach(['total','pending','sending','sent','failed','skipped'] as $k):?><td><?= (int)$r[$k] ?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table></div></div>
