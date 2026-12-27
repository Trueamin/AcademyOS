<?php
use App\Admin\App;
$qs = fn(array $o = []) => 'index.php?' . http_build_query(array_filter(['p' => 'users', 'q' => $q, 'level' => $level, 'st' => $st, 'sort' => $sort] + ['page' => null], fn($v) => $v !== '' && $v !== null) + $o);
?>
<div class="prompt" dir="ltr"><span class="ps">admin@academy:~/users$</span> <span class="cmd">ls -la <?= $q !== '' ? '| grep ' . e($q) : '' ?></span></div>

<form class="toolbar" method="get" action="index.php">
  <input type="hidden" name="p" value="users">
  <input class="inp" name="q" value="<?= e($q) ?>" placeholder="جست‌وجو: نام، @یوزرنیم، آیدی تلگرام" dir="auto">
  <select class="inp" name="level"><option value="">همهٔ سطح‌ها</option><?php foreach (['beginner' => 'مبتدی', 'intermediate' => 'متوسط', 'advanced' => 'پیشرفته'] as $k => $l): ?><option value="<?= $k ?>" <?= $level === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
  <select class="inp" name="st"><option value="">همهٔ وضعیت‌ها</option><?php foreach (['active' => 'فعال ۷ روز اخیر', 'inactive' => 'غیرفعال ۳۰ روز', 'banned' => 'مسدود'] as $k => $l): ?><option value="<?= $k ?>" <?= $st === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
  <select class="inp" name="sort"><?php foreach (['new' => 'جدیدترین', 'xp' => 'بیشترین XP', 'seen' => 'آخرین بازدید'] as $k => $l): ?><option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
  <button class="btn primary" type="submit">اعمال</button>
  <span class="dim"><?= (int) $total ?> کاربر</span>
</form>

<div class="box"><div class="box-b flush">
<table class="tbl">
  <thead><tr><th>#</th><th>کاربر</th><th>تلگرام</th><th>سطح</th><th>XP</th><th>استریک</th><th>آخرین بازدید</th><th>وضعیت</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $u): ?>
    <tr>
      <td class="num"><?= (int) $u['id'] ?></td>
      <td><a href="<?= e(App::url('users', ['a' => 'view', 'id' => $u['id']])) ?>"><?= e($u['display_name']) ?></a></td>
      <td dir="ltr" class="dim"><?= $u['username'] ? '@' . e($u['username']) : e($u['telegram_id']) ?></td>
      <td><span class="badge lv-<?= e($u['skill_level']) ?>"><?= e($u['skill_level']) ?></span></td>
      <td class="num"><?= (int) $u['xp'] ?></td>
      <td class="num"><?= (int) $u['streak_current'] ?>🔥</td>
      <td><?= e(time_ago($u['last_seen_at'])) ?></td>
      <td><?= $u['is_banned'] ? '<span class="badge bad">مسدود</span>' : ($u['bot_blocked'] ? '<span class="badge warn">بلاک ربات</span>' : '<span class="badge ok">فعال</span>') ?></td>
    </tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="8" class="center dim">کاربری پیدا نشد.</td></tr><?php endif; ?>
  </tbody>
</table></div></div>

<?php if ($pages > 1): ?>
<nav class="pager" dir="ltr">
  <?php for ($i = max(1, $page - 3); $i <= min($pages, $page + 3); $i++): ?>
    <a class="pg <?= $i === $page ? 'cur' : '' ?>" href="<?= e($qs(['page' => $i])) ?>"><?= $i ?></a>
  <?php endfor; ?>
</nav>
<?php endif; ?>
