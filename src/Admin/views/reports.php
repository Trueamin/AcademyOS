<?php use App\Admin\App; ?>
<div class="page-h"><h1>📊 گزارش عملکرد آکادمی</h1><a class="btn" href="<?= e(App::url('reports',['a'=>'csv'])) ?>">CSV</a></div>
<p class="hint">قابل چاپ از منوی چاپ مرورگر. فعالیت روزانه از <?= e($d['since']) ?> ثبت می‌شود؛ دادهٔ تاریخیِ ثبت‌نشده برآورد نمی‌شود.</p>
<div class="box"><div class="box-h">کاربران و یادگیری</div><div class="box-b"><div class="grid2">
<?php foreach(['users'=>'کاربران','dau'=>'DAU (امروز)','wau'=>'WAU (۷ روز تقویمی)','mau'=>'MAU (۳۰ روز تقویمی)','avg_xp'=>'میانگین XP','avg_placement'=>'میانگین نمره تعیین سطح','lessons_started'=>'درس‌های شروع‌شده','lessons_completed'=>'درس‌های تکمیل‌شده','paths_started'=>'مسیرهای شروع‌شده','paths_completed'=>'مسیرهای تکمیل‌شده','avg_lesson_score'=>'میانگین نمره درس تکمیل‌شده','solved_exercises'=>'تمرین‌های حل‌شده (کاربر/تمرین یکتا)','completed_projects'=>'پروژه‌های تکمیل‌شده'] as $k=>$label): ?>
<div><span class="muted"><?= e($label) ?></span> <b class="num"><?= $d['stats'][$k]===null?'—':e(number_format((float)$d['stats'][$k],str_starts_with($k,'avg')?1:0)) ?></b></div><?php endforeach; ?>
</div></div></div>
<div class="grid2">
<div class="box"><div class="box-h">Retention دقیق بر مبنای روز ثبت‌نام</div><div class="box-b">
<p class="hint">فقط cohortهایی که روز هدف آن‌ها کامل گذشته است. بازگشت دقیقاً در روز D+n.</p>
<?php foreach($d['retention'] as $r): ?><p dir="ltr">D<?= (int)$r['day'] ?>: <?= $r['rate']===null?'N/A':e($r['rate'].'%') ?> (<?= (int)$r['returned'] ?>/<?= (int)$r['eligible'] ?>)</p><meter min="0" max="100" value="<?= e($r['rate']??0) ?>"></meter><?php endforeach; ?>
</div></div>
<div class="box"><div class="box-h">قیف تکمیل یادگیری (کاربر یکتا)</div><div class="box-b">
<?php foreach($d['funnel'] as $k=>$v): $pct=$d['stats']['users']?100*$v/$d['stats']['users']:0; ?><p><?= e($k) ?> · <?= (int)$v ?> (<?= e(round($pct,1)) ?>%)</p><meter min="0" max="100" value="<?= e($pct) ?>"></meter><?php endforeach; ?>
</div></div></div>
<div class="box"><div class="box-h">محبوب‌ترین مسیرها</div><div class="box-b flush"><table class="tbl"><thead><tr><th>مسیر</th><th>ثبت‌نام</th><th>تکمیل</th><th>نرخ تکمیل</th></tr></thead><tbody>
<?php foreach($d['popular'] as $r):?><tr><td><?= e($r['title']) ?></td><td><?= (int)$r['enrolled'] ?></td><td><?= (int)$r['completed'] ?></td><td><?= $r['enrolled']?e(round(100*$r['completed']/$r['enrolled'],1).'%'):'—' ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<div class="box"><div class="box-h">دریافت درگاه و فروش (تومان)</div><div class="box-b"><p>دریافتی ناخالص امروز: <?= e(number_format($d['cash']['today'])) ?> · ماه تقویمی: <?= e(number_format($d['cash']['month'])) ?> · فروش کالا و پلن ماه (بدون شارژ و بازپرداخت): <?= e(number_format($d['cash']['sales'])) ?></p><p>کل تراکنش‌های بازپرداخت‌شده: <?= e(number_format($d['cash']['refunds_total'])) ?> تومان. دریافت ناخالص شامل شارژ کیف پول است؛ خرید از موجودی دوباره در دریافت درگاهی شمرده نمی‌شود.</p>
<?php $max=max([1,...array_map(fn($r)=>(int)$r['gross'],$d['money'])]);foreach($d['money'] as $r):?><div class="reportbar"><span dir="ltr"><?= e($r['day']) ?></span><meter min="0" max="<?= $max ?>" value="<?= (int)$r['gross'] ?>"></meter><b><?= e(number_format((int)$r['gross'])) ?></b></div><?php endforeach; ?>
</div></div>
<div class="box"><div class="box-h">مصرف و هزینهٔ ۳۰ روز اخیر AI</div><div class="box-b flush"><table class="tbl"><thead><tr><th>روز</th><th>درخواست</th><th>توکن ورودی</th><th>توکن خروجی</th><th>هزینهٔ تخمینی USD</th></tr></thead><tbody><?php foreach($d['ai'] as $r):?><tr><?php foreach($r as $v):?><td><?= e($v) ?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table></div></div>
