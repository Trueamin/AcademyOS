<?php
use App\Admin\App;
use App\Core\Security;

$cell = static function (string $name, array $f, array $row) use ($labels): string {
    $v = $row[$name] ?? null;
    switch ($f['type']) {
        case 'relation':
            return $v ? e($labels[$name][(int) $v] ?? ('#' . $v)) : '<span class="dim">—</span>';
        case 'select':
            $l = $f['options'][$v] ?? $v;
            $cls = $name === 'status' ? ($v === 'published' ? 'ok' : 'warn') : (str_contains($name, 'level') ? 'lv-' . $v : '');
            return '<span class="badge ' . e($cls) . '">' . e($l) . '</span>';
        case 'bool':
            return $v ? '<span class="pos">✔</span>' : '<span class="dim">✖</span>';
        case 'int':
            return '<span class="num">' . e($v) . '</span>';
        case 'url':
            return '<span dir="ltr" class="dim">' . e(str_cut((string) $v, 40)) . '</span>';
        default:
            return e(str_cut(preg_replace('/\s+/u', ' ', (string) $v) ?? '', 70));
    }
};
$base = array_filter(['p' => $key, 'q' => $q] + array_combine(array_map(fn($k) => 'f_' . $k, array_keys($filters)), array_values($filters)), fn($x) => $x !== '');
$qs = fn(array $o = []) => 'index.php?' . http_build_query($base + $o);
$back = $qs($page > 1 ? ['page' => $page] : []);
$newParams = ['a' => 'new', 'back' => $back] + $filters; // prefill relation filters in new form
?>
<div class="prompt" dir="ltr"><span class="ps">admin@academy:~/<?= e($key) ?>$</span> <span class="cmd">ls -l <?= e($key) ?>/</span></div>

<div class="page-h">
  <h1><?= e($r['icon']) ?> <?= e($r['title']) ?> <small><?= (int) $total ?> مورد</small></h1>
  <a class="btn primary" href="<?= e(App::url($key, array_merge(['a' => 'new', 'back' => $back], $filters))) ?>">+ افزودن <?= e($r['singular']) ?></a>
</div>

<form class="toolbar" method="get" action="index.php">
  <input type="hidden" name="p" value="<?= e($key) ?>">
  <?php if (!empty($r['search'])): ?><input class="inp" name="q" value="<?= e($q) ?>" placeholder="جست‌وجو…" dir="auto"><?php endif; ?>
  <?php foreach ($r['filters'] ?? [] as $fn): $f = $r['fields'][$fn] ?? null; if (!$f) { continue; }
      $opts = $f['type'] === 'relation' ? ($labels[$fn] ?? []) : ($f['options'] ?? []); ?>
    <select class="inp" name="f_<?= e($fn) ?>"><option value="">— <?= e($f['label']) ?> —</option>
      <?php foreach ($opts as $ov => $ol): ?><option value="<?= e($ov) ?>" <?= ((string) ($filters[$fn] ?? '') === (string) $ov) ? 'selected' : '' ?>><?= e(str_cut((string) $ol, 50)) ?></option><?php endforeach; ?>
    </select>
  <?php endforeach; ?>
  <button class="btn" type="submit">فیلتر</button>
  <?php if ($q !== '' || $filters): ?><a class="btn ghost" href="<?= e(App::url($key)) ?>">پاک کردن</a><?php endif; ?>
</form>

<div class="box"><div class="box-b flush">
<table class="tbl">
  <thead><tr><th>#</th><?php foreach ($r['list'] as $c): ?><th><?= e($r['fields'][$c]['label'] ?? $c) ?></th><?php endforeach; ?><th class="act-h">عملیات</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $row): ?>
    <tr>
      <td class="num dim"><?= (int) $row['id'] ?></td>
      <?php foreach ($r['list'] as $c): ?><td><?= $cell($c, $r['fields'][$c], $row) ?></td><?php endforeach; ?>
      <td class="acts">
        <a class="lnk" href="<?= e(App::url($key, ['a' => 'edit', 'id' => $row['id'], 'back' => $back])) ?>">ویرایش</a>
        <?php foreach ($r['row_links'] ?? [] as [$ll, $lres, $lfk]): ?><a class="lnk alt" href="<?= e(App::url($lres, ['f_' . $lfk => $row['id']])) ?>"><?= e($ll) ?></a><?php endforeach; ?>
        <form method="post" action="<?= e(App::url($key, ['a' => 'delete'])) ?>" class="inline" data-confirm="«<?= e(str_cut((string) ($row['title'] ?? $row['question'] ?? '#' . $row['id']), 40)) ?>» حذف شود؟ این کار برگشت‌پذیر نیست و داده‌های وابسته هم پاک می‌شوند.">
          <?= Security::csrfField() ?><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>"><button class="lnk del" type="submit">حذف</button>
        </form>
      </td>
    </tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="<?= count($r['list']) + 2 ?>" class="center dim">موردی پیدا نشد. با دکمهٔ «افزودن» شروع کن.</td></tr><?php endif; ?>
  </tbody>
</table></div></div>

<?php if ($pages > 1): ?>
<nav class="pager" dir="ltr"><?php for ($i = max(1, $page - 3); $i <= min($pages, $page + 3); $i++): ?><a class="pg <?= $i === $page ? 'cur' : '' ?>" href="<?= e($qs(['page' => $i])) ?>"><?= $i ?></a><?php endfor; ?></nav>
<?php endif; ?>
