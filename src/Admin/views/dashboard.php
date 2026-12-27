<?php
use App\Admin\App;
$max = max(1, ...array_column($series, 'v'));
$cards = [
    ['users', 'کاربران', $stats['users'], '👥'],
    ['new_today', 'ثبت‌نام امروز', $stats['new_today'], '✨'],
    ['dau', 'فعال ۲۴ ساعت', $stats['dau'], '⚡'],
    ['mau', 'فعال ۳۰ روز', $stats['mau'], '📅'],
    ['enroll', 'ثبت‌نام در مسیرها', $stats['enroll'], '🗺'],
    ['lessons_done', 'درس‌های تمام‌شده', $stats['lessons_done'], '✅'],
    ['attempts', 'تمرین‌های پاسخ‌داده', $stats['attempts'], '✍️'],
    ['interviews', 'مصاحبه‌های کامل', $stats['interview_done'], '⌘'],
    ['correct_rate', 'نرخ پاسخ درست', $stats['correct_rate'] . '%', '🎯'],
];
?>
<div class="prompt" dir="ltr"><span class="ps">admin@academy:~$</span> <span class="cmd">./report --today</span></div>

<div class="stats">
  <?php foreach ($cards as [$k, $label, $val, $ic]): ?>
    <div class="stat"><div class="stat-k" dir="ltr">$ cat <?= e($k) ?></div><div class="stat-v"><?= e($val) ?></div><div class="stat-l"><?= $ic ?> <?= e($label) ?></div></div>
  <?php endforeach; ?>
</div>

<div class="grid2">
  <div class="box">
    <div class="box-h">ثبت‌نام ۱۴ روز اخیر <small dir="ltr">users/day</small></div>
    <div class="box-b">
      <div class="bars" role="img" aria-label="registrations">
        <?php foreach ($series as $s): ?>
          <div class="bar-col" title="<?= e(jdate($s['d'], false)) ?>: <?= (int) $s['v'] ?>"><span class="bar-n"><?= (int) $s['v'] ?></span><div class="bar" style="height:<?= max(3, (int) round($s['v'] / $max * 100)) ?>%"></div><span class="bar-d"><?= e(substr(fa_num(jdate($s['d'], false)), -2)) ?></span></div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="box">
    <div class="box-h">وضعیت سیستم <small dir="ltr">systemctl status</small></div>
    <div class="box-b sys" dir="ltr">
      <div><span class="dot ok"></span> php-fpm <b><?= e($health['php']) ?></b> <em>active</em></div>
      <div><span class="dot ok"></span> mysql <b><?= e(explode('-', $health['db'])[0]) ?></b> <em>active</em></div>
      <div><span class="dot <?= $health['bot'] ? 'ok' : 'bad' ?>"></span> telegram-bot <b><?= e($health['bot'] ?? 'not configured') ?></b></div>
      <div><span class="dot <?= $health['cron'] ? 'ok' : 'warn' ?>"></span> cron <b><?= $health['cron'] ? e(time_ago($health['cron'])) : 'never ran' ?></b></div>
      <div><span class="dot <?= $health['errors24'] ? 'bad' : 'ok' ?>"></span> errors(24h) <b><?= (int) $health['errors24'] ?></b></div>
      <div><span class="dot <?= $health['maintenance'] ? 'warn' : 'ok' ?>"></span> maintenance <b><?= $health['maintenance'] ? 'ON' : 'off' ?></b></div>
      <div><span class="dot ok"></span> content <b><?= (int) $health['published_paths'] ?> paths · <?= (int) $health['lessons'] ?> lessons</b></div>
    </div>
  </div>
</div>

<div class="grid2">
  <div class="box">
    <div class="box-h">محبوب‌ترین مسیرها <small dir="ltr">ls -S paths/</small></div>
    <div class="box-b">
      <?php $pm = max(1, ...array_map(fn($p) => (int) $p['enrolled'], $paths ?: [['enrolled' => 1]])); foreach ($paths as $p): ?>
        <div class="row-bar"><span class="rb-l"><?= e($p['icon']) ?> <?= e($p['title']) ?></span><span class="rb-b" dir="ltr"><?= e(abar($p['enrolled'] / $pm * 100, 18)) ?></span><span class="rb-v"><?= (int) $p['enrolled'] ?> <small>(<?= (int) $p['done'] ?>✓)</small></span></div>
      <?php endforeach; if (!$paths): ?><p class="dim">هنوز مسیری منتشر نشده.</p><?php endif; ?>
    </div>
  </div>

  <div class="box">
    <div class="box-h">آمار یادگیری <small dir="ltr">cat metrics</small></div>
    <div class="box-b">
      <div class="kv"><span>میانگین XP هر کاربر</span><b><?= (int) $stats['avg_xp'] ?></b></div>
      <div class="kv"><span>میانگین نمرهٔ تعیین سطح</span><b><?= (int) $stats['avg_placement'] ?>%</b></div>
      <div class="kv"><span>مسیرهای تکمیل‌شده</span><b><?= (int) $stats['completed_paths'] ?></b></div>
      <div class="kv"><span>نرخ بازگشت کاربران</span><b><?= (int) $stats['returning'] ?>%</b></div>
      <div class="kv"><span>فعال هفتگی (WAU)</span><b><?= (int) $stats['wau'] ?></b></div>
      <div class="kv"><span>ربات را بلاک کرده‌اند</span><b><?= (int) $stats['blocked'] ?></b></div>
      <?php $lv = ['beginner' => 0, 'intermediate' => 0, 'advanced' => 0]; foreach ($levels as $l) { $lv[$l['skill_level']] = (int) $l['c']; } $tot = max(1, array_sum($lv)); ?>
      <div class="levels" dir="ltr">
        <?php foreach (['beginner' => 'beginner', 'intermediate' => 'intermediate', 'advanced' => 'advanced'] as $k => $lab): ?>
          <div class="lv"><span><?= $lab ?></span><span class="rb-b"><?= e(abar($lv[$k] / $tot * 100, 14)) ?></span><b><?= $lv[$k] ?></b></div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<div class="box">
  <div class="box-h">آخرین کاربران <small dir="ltr">tail users</small></div>
  <div class="box-b flush">
    <table class="tbl">
      <thead><tr><th>#</th><th>نام</th><th>یوزرنیم</th><th>سطح</th><th>XP</th><th>عضویت</th></tr></thead>
      <tbody>
      <?php foreach ($latest as $u): ?>
        <tr><td class="num"><?= (int) $u['id'] ?></td><td><a href="<?= e(App::url('users', ['a' => 'view', 'id' => $u['id']])) ?>"><?= e($u['display_name']) ?></a></td><td dir="ltr"><?= $u['username'] ? '@' . e($u['username']) : '—' ?></td><td><span class="badge lv-<?= e($u['skill_level']) ?>"><?= e($u['skill_level']) ?></span></td><td class="num"><?= (int) $u['xp'] ?></td><td><?= e(jdate($u['created_at'])) ?></td></tr>
      <?php endforeach; if (!$latest): ?><tr><td colspan="6" class="dim center">هنوز کاربری ثبت‌نام نکرده است.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
