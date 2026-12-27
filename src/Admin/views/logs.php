<?php
use App\Admin\App;
use App\Core\Security;
?>
<div class="prompt" dir="ltr"><span class="ps">root@academy:/var/log$</span> <span class="cmd">tail -f academy.log</span></div>
<div class="page-h"><h1>📜 لاگ‌ها و ممیزی</h1>
<?php if (App::role() === 'owner'): ?><form method="post" action="<?= e(App::url('logs', ['a' => 'clear'])) ?>" data-confirm="همهٔ لاگ‌های دیتابیس پاک شود؟"><?= Security::csrfField() ?><button class="btn danger" type="submit">پاک‌کردن لاگ‌ها</button></form><?php endif; ?></div>

<form class="toolbar" method="get" action="index.php"><input type="hidden" name="p" value="logs">
  <select class="inp" name="level"><option value="">همهٔ سطح‌ها</option><?php foreach (['debug', 'info', 'warning', 'error', 'critical'] as $l): ?><option <?= $level === $l ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
  <button class="btn" type="submit">فیلتر</button></form>

<div class="box"><div class="box-h">رویدادهای برنامه <small dir="ltr">logs table</small></div><div class="box-b flush">
<table class="tbl"><thead><tr><th>زمان</th><th>سطح</th><th>کانال</th><th>پیام</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
  <tr><td dir="ltr" class="dim"><?= e(substr($r['created_at'], 5)) ?></td><td><span class="badge <?= in_array($r['level'], ['error', 'critical'], true) ? 'bad' : ($r['level'] === 'warning' ? 'warn' : '') ?>"><?= e($r['level']) ?></span></td><td dir="ltr"><?= e($r['channel']) ?></td>
  <td dir="auto"><?= e(str_cut($r['message'], 160)) ?><?php if ($r['context']): ?><details><summary class="dim">جزئیات</summary><pre class="ctx" dir="ltr"><?= e(str_cut((string) $r['context'], 1500)) ?></pre></details><?php endif; ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="4" class="center dim">لاگی ثبت نشده ✔</td></tr><?php endif; ?></tbody></table></div></div>

<div class="grid2">
  <div class="box"><div class="box-h">ممیزی عملیات مدیران <small dir="ltr">audit_log</small></div><div class="box-b flush"><table class="tbl"><tbody>
  <?php foreach ($audit as $a): ?><tr><td dir="ltr" class="dim"><?= e(substr($a['created_at'], 5, 11)) ?></td><td dir="ltr"><?= e($a['username'] ?? '-') ?></td><td dir="ltr"><b><?= e($a['action']) ?></b> <?= e($a['entity']) ?><?= $a['entity_id'] !== null ? '#' . e($a['entity_id']) : '' ?></td></tr><?php endforeach; if (!$audit): ?><tr><td class="dim center">—</td></tr><?php endif; ?>
  </tbody></table></div></div>
  <div class="box"><div class="box-h">فایل لاگ امروز <small dir="ltr">storage/logs</small></div><div class="box-b"><pre class="ctx" dir="ltr"><?= $tail !== '' ? e($tail) : '(empty)' ?></pre></div></div>
</div>
