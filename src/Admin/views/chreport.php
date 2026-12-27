<?php use App\Admin\App; ?>
<div class="prompt" dir="ltr"><span class="ps">admin@academy:~/reports$</span> <span class="cmd">./challenges --summary</span></div>
<div class="page-h"><h1>📈 گزارش چالش‌ها</h1></div>
<div class="box"><div class="box-h">عملکرد هر چالش</div><div class="box-b flush">
<table class="tbl"><thead><tr><th>چالش</th><th>نوع</th><th>سختی</th><th>تلاش</th><th>کاربر</th><th>حل‌کننده</th><th>نرخ موفقیت</th><th>میانگین زمان</th></tr></thead><tbody>
<?php foreach ($rows as $r): $rate = $r['users'] ? (int) round($r['solvers'] / $r['users'] * 100) : 0; ?>
  <tr><td><a href="<?= e(App::url('challenges', ['a' => 'edit', 'id' => $r['id']])) ?>"><?= e($r['title']) ?></a></td><td><?= e($r['type']) ?></td><td class="num"><?= (int) $r['difficulty'] ?></td><td class="num"><?= (int) $r['attempts'] ?></td><td class="num"><?= (int) $r['users'] ?></td><td class="num"><?= (int) $r['solvers'] ?></td>
  <td dir="ltr"><?= e(abar((float) $rate, 10)) ?> <?= $rate ?>%</td><td class="num"><?= $r['avg_time'] !== null ? (int) round((float) $r['avg_time']) . 's' : '—' ?></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<div class="grid2">
  <div class="box"><div class="box-h">برترین حل‌کننده‌ها</div><div class="box-b flush"><table class="tbl"><thead><tr><th>#</th><th>کاربر</th><th>حل‌شده</th><th>امتیاز</th></tr></thead><tbody>
    <?php foreach ($top as $i => $t): ?><tr><td class="num"><?= $i + 1 ?></td><td><a href="<?= e(App::url('users', ['a' => 'view', 'id' => $t['id']])) ?>"><?= e($t['display_name']) ?></a></td><td class="num"><?= (int) $t['solved'] ?></td><td class="num"><?= (int) $t['pts'] ?></td></tr><?php endforeach; ?></tbody></table></div></div>
  <div class="box"><div class="box-h">مسابقه‌ها</div><div class="box-b flush"><table class="tbl"><thead><tr><th>عنوان</th><th>وضعیت</th><th>شرکت‌کننده</th></tr></thead><tbody>
    <?php foreach ($contests as $c): ?><tr><td><?= e($c['title']) ?></td><td><?= e($c['status']) ?></td><td class="num"><?= (int) $c['players'] ?></td></tr><?php endforeach; ?></tbody></table></div></div>
</div>
