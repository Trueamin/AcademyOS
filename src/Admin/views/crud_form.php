<?php
use App\Admin\App;
use App\Core\Security;
?>
<div class="prompt" dir="ltr"><span class="ps">admin@academy:~/<?= e($key) ?>$</span> <span class="cmd"><?= $id ? 'nano ' . e($key) . '/' . (int) $id : 'touch new_' . e($r['singular'] === 'مسیر' ? 'path' : $key) ?></span></div>

<div class="page-h"><h1><?= e($r['icon']) ?> <?= e($title) ?></h1><a class="btn ghost" href="<?= e($back) ?>">← بازگشت</a></div>

<?php if ($errors): ?><div class="flash err" role="alert"><div><?php foreach ($errors as $er): ?><div>✖ <?= e($er) ?></div><?php endforeach; ?></div></div><?php endif; ?>

<form method="post" action="<?= e(App::url($key, ['a' => 'save'])) ?>" class="form" id="crudForm">
  <?= Security::csrfField() ?>
  <input type="hidden" name="id" value="<?= (int) $id ?>">
  <input type="hidden" name="back" value="<?= e($back) ?>">
  <div class="box"><div class="box-b fields">
  <?php foreach ($r['fields'] as $name => $f): $val = $values[$name] ?? ''; $ltr = !empty($f['ltr']) ? ' dir="ltr"' : ' dir="auto"'; ?>
    <div class="field <?= in_array($f['type'], ['textarea', 'lines', 'blocks'], true) ? 'wide' : '' ?>">
      <label for="f_<?= e($name) ?>"><?= e($f['label']) ?><?= !empty($f['required']) ? ' <i class="req">*</i>' : '' ?></label>
      <?php switch ($f['type']):
        case 'datetime': ?>
          <input class="inp" id="f_<?= e($name) ?>" name="<?= e($name) ?>" value="<?= e($val) ?>" maxlength="19" dir="ltr" placeholder="2026-12-31 18:30"<?= !empty($f['required']) ? ' required' : '' ?>>
        <?php break; case 'text': case 'url': ?>
          <input class="inp" id="f_<?= e($name) ?>" name="<?= e($name) ?>" value="<?= e($val) ?>" maxlength="<?= (int) ($f['max'] ?? 255) ?>"<?= $ltr ?><?= !empty($f['required']) ? ' required' : '' ?>>
        <?php break; case 'textarea': ?>
          <textarea class="inp tall" id="f_<?= e($name) ?>" name="<?= e($name) ?>" rows="4" maxlength="<?= (int) ($f['max'] ?? 5000) ?>"<?= $ltr ?>><?= e($val) ?></textarea>
        <?php break; case 'lines': ?>
          <textarea class="inp tall" id="f_<?= e($name) ?>" name="<?= e($name) ?>" rows="5" dir="auto"><?= e($val) ?></textarea>
        <?php break; case 'int': ?>
          <input class="inp" type="number" id="f_<?= e($name) ?>" name="<?= e($name) ?>" value="<?= e($val) ?>" dir="ltr"<?= isset($f['min']) ? ' min="' . (int) $f['min'] . '"' : '' ?><?= isset($f['max']) ? ' max="' . (int) $f['max'] . '"' : '' ?>>
        <?php break; case 'bool': ?>
          <label class="switch"><input type="checkbox" name="<?= e($name) ?>" value="1" <?= (string) $val === '1' ? 'checked' : '' ?>><span class="sl"></span></label>
        <?php break; case 'select': ?>
          <select class="inp" id="f_<?= e($name) ?>" name="<?= e($name) ?>"><?php foreach ($f['options'] as $ov => $ol): ?><option value="<?= e($ov) ?>" <?= (string) $val === (string) $ov ? 'selected' : '' ?>><?= e($ol) ?></option><?php endforeach; ?></select>
        <?php break; case 'relation': ?>
          <select class="inp" id="f_<?= e($name) ?>" name="<?= e($name) ?>"><?php if (!empty($f['nullable'])): ?><option value="">— هیچ —</option><?php else: ?><option value="">— انتخاب کن —</option><?php endif; ?>
            <?php foreach ($options[$name] as $ov => $ol): ?><option value="<?= (int) $ov ?>" <?= (string) $val === (string) $ov ? 'selected' : '' ?>><?= e(str_cut($ol, 70)) ?></option><?php endforeach; ?></select>
        <?php break; case 'blocks': ?>
          <div class="blocks-editor" id="blocksEditor" data-input="f_<?= e($name) ?>"></div>
          <textarea id="f_<?= e($name) ?>" name="<?= e($name) ?>" hidden><?= e($val) ?></textarea>
      <?php endswitch; ?>
      <?php if (!empty($f['help'])): ?><small class="help"><?= e($f['help']) ?></small><?php endif; ?>
    </div>
  <?php endforeach; ?>
  </div></div>
  <div class="form-f"><button class="btn primary" type="submit">💾 ذخیره</button><a class="btn ghost" href="<?= e($back) ?>">انصراف</a></div>
</form>
