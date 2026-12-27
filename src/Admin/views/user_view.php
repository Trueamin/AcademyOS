<?php
use App\Admin\App;
use App\Core\Security;
use App\Services\Gamify;
$prog = Gamify::progress((int) $u['xp']);
$self = ['none' => 'بدون تجربه', 'some' => 'کمی بلد', 'experienced' => 'باتجربه'][$u['self_level']] ?? '—';
$interests = array_map(fn($k) => \App\Services\Catalog::INTERESTS[$k][0] ?? $k, (array) json_dec($u['interests'], []));
?>
<div class="prompt" dir="ltr"><span class="ps">admin@academy:~/users$</span> <span class="cmd">cat user_<?= (int) $u['id'] ?>.json</span></div>

<div class="grid2">
  <div class="box">
    <div class="box-h"><?= e($u['display_name']) ?> <small dir="ltr">#<?= (int) $u['id'] ?><?= $u['username'] ? ' · @' . e($u['username']) : '' ?></small></div>
    <div class="box-b">
      <div class="kv"><span>تلگرام</span><b dir="ltr"><?= e($u['telegram_id']) ?></b></div>
      <div class="kv"><span>سطح</span><b><span class="badge lv-<?= e($u['skill_level']) ?>"><?= e($u['skill_level']) ?></span> <?= $u['placement_score'] !== null ? '(آزمون ' . (int) $u['placement_score'] . '%)' : '' ?></b></div>
      <div class="kv"><span>خودارزیابی</span><b><?= e($self) ?></b></div>
      <div class="kv"><span>هدف</span><b><?= e(\App\Services\Catalog::GOALS[$u['goal']] ?? '—') ?></b></div>
      <div class="kv"><span>علاقه‌ها</span><b><?= $interests ? e(implode('، ', $interests)) : '—' ?></b></div>
      <div class="kv"><span>زمان روزانه</span><b><?= (int) $u['daily_minutes'] ?> دقیقه</b></div>
      <div class="kv"><span>XP / سطح</span><b><?= (int) $u['xp'] ?> / <?= (int) $prog['level'] ?> <small dir="ltr"><?= e(abar($prog['pct'], 10)) ?></small></b></div>
      <div class="kv"><span>استریک</span><b><?= (int) $u['streak_current'] ?> (رکورد <?= (int) $u['streak_best'] ?>)</b></div>
      <div class="kv"><span>درس‌ها / تمرین‌ها</span><b><?= (int) $lessons ?> / <?= (int) $att['n'] ?> <?= $att['n'] ? '(' . (int) round($att['ok'] / $att['n'] * 100) . '% درست)' : '' ?></b></div>
      <div class="kv"><span>عضویت</span><b><?= e(jdate($u['created_at'])) ?></b></div>
      <div class="kv"><span>آخرین بازدید</span><b><?= e(jdate($u['last_seen_at'])) ?></b></div>
      <div class="kv"><span>وضعیت</span><b><?= $u['is_banned'] ? '<span class="badge bad">مسدود</span> ' . e($u['ban_reason'] ?? '') : '<span class="badge ok">فعال</span>' ?></b></div>
    </div>
  </div>

  <div class="box">
    <div class="box-h">عملیات <small dir="ltr">./manage</small></div>
    <div class="box-b stack">
      <?php if ($u['is_banned']): ?>
        <form method="post" action="<?= e(App::url('users', ['a' => 'act'])) ?>"><?= Security::csrfField() ?><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="do" value="unban"><button class="btn ok-btn" type="submit">رفع مسدودیت</button></form>
      <?php else: ?>
        <form method="post" class="row-form" action="<?= e(App::url('users', ['a' => 'act'])) ?>"><?= Security::csrfField() ?><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="do" value="ban"><input class="inp" name="reason" maxlength="250" placeholder="دلیل مسدودسازی (اختیاری)"><button class="btn danger" type="submit">مسدود کن</button></form>
      <?php endif; ?>
      <?php if (App::isAdmin()): ?>
        <form method="post" class="row-form" action="<?= e(App::url('users', ['a' => 'act'])) ?>"><?= Security::csrfField() ?><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="do" value="xp"><input class="inp" name="amount" type="number" min="1" max="10000" placeholder="مقدار XP" dir="ltr"><button class="btn" type="submit">هدیهٔ XP</button></form>
      <?php endif; ?>
      <form method="post" action="<?= e(App::url('users', ['a' => 'act'])) ?>" data-confirm="آزمون تعیین سطح این کاربر بازنشانی شود؟"><?= Security::csrfField() ?><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="do" value="reset_placement"><button class="btn ghost" type="submit">بازنشانی آزمون تعیین سطح</button></form>
      <form method="post" action="<?= e(App::url('users', ['a' => 'act'])) ?>"><?= Security::csrfField() ?><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="do" value="message">
        <textarea class="inp" name="text" rows="3" maxlength="3500" placeholder="ارسال پیام مستقیم به کاربر در تلگرام…"></textarea><button class="btn primary" type="submit">ارسال پیام</button></form>
    </div>
  </div>
</div>

<div class="grid2">
  <div class="box"><div class="box-h">مسیرهای کاربر</div><div class="box-b">
    <?php foreach ($paths as $p): ?>
      <div class="row-bar"><span class="rb-l"><?= e($p['icon']) ?> <?= e($p['title']) ?></span><span class="rb-b" dir="ltr"><?= e(abar($p['progress']['pct'], 14)) ?></span><span class="rb-v"><?= $p['progress']['done'] ?>/<?= $p['progress']['total'] ?></span></div>
    <?php endforeach; if (!$paths): ?><p class="dim">در هیچ مسیری ثبت‌نام نکرده است.</p><?php endif; ?>
    <?php if ($skills): ?><h4>مهارت‌ها</h4><?php foreach ($skills as $s): ?><div class="kv"><span><?= e($s['skill']) ?></span><b dir="ltr"><?= str_repeat('●', (int) $s['level']) . str_repeat('○', 5 - (int) $s['level']) ?></b></div><?php endforeach; endif; ?>
    <?php if ($weak): ?><h4>نقاط ضعف</h4><?php foreach ($weak as $w): ?><div class="kv"><span><?= e($w['title']) ?></span><b>تسلط <?= (int) $w['mastery'] ?>%</b></div><?php endforeach; endif; ?>
  </div></div>
  <div class="box"><div class="box-h">تاریخچهٔ XP <small dir="ltr">tail xp_log</small></div><div class="box-b flush">
    <table class="tbl"><tbody>
    <?php foreach ($xp as $x): ?><tr><td class="num pos">+<?= (int) $x['amount'] ?></td><td dir="ltr"><?= e($x['reason']) ?></td><td class="dim"><?= e(jdate($x['created_at'])) ?></td></tr><?php endforeach; if (!$xp): ?><tr><td class="dim center">—</td></tr><?php endif; ?>
    </tbody></table>
  </div></div>
</div>
<a class="btn ghost" href="<?= e(App::url('users')) ?>">← لیست کاربران</a>
