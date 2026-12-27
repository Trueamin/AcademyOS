<?php
use App\Admin\App;
use App\Core\Security;
use App\Services\Runner\Runner;
$f = fn(string $do) => '<form method="post" action="' . e(App::url('runner')) . '" class="form">' . Security::csrfField() . '<input type="hidden" name="do" value="' . $do . '">';
?>
<div class="prompt" dir="ltr"><span class="ps">root@academy:/etc/academy$</span> <span class="cmd">nano runner.conf</span></div>
<div class="page-h"><h1>🧪 اجرای امن کد (Sandbox)</h1></div>
<div class="flash <?= $s['provider'] === 'none' ? 'err' : 'ok' ?>"><span><?= $s['provider'] === 'none' ? '⚠' : '✔' ?></span> <?= $s['provider'] === 'none' ? 'هیچ اجراکننده‌ای تنظیم نیست؛ تمرین‌های کدنویسی/باگ و چالش‌های کد «تأییدشده» نخواهند بود (کاربر پیام صادقانه می‌بیند).' : 'اجراکننده فعال است: ' . e($s['provider']) ?></div>

<div class="grid2">
  <div class="box"><div class="box-h">تنظیمات <small dir="ltr">[runner]</small></div><div class="box-b">
    <?= $f('save') ?>
      <div class="field"><label>سرویس</label><select class="inp" name="runner_provider">
        <option value="none" <?= $s['provider'] === 'none' ? 'selected' : '' ?>>غیرفعال</option>
        <option value="piston" <?= $s['provider'] === 'piston' ? 'selected' : '' ?>>Piston (خودمیزبان)</option>
        <option value="judge0" <?= $s['provider'] === 'judge0' ? 'selected' : '' ?>>Judge0 (CE خودمیزبان یا RapidAPI)</option></select></div>
      <div class="field"><label>آدرس سرویس</label><input class="inp" name="runner_url" dir="ltr" value="<?= e($s['url']) ?>" placeholder="https://piston.example.com"></div>
      <div class="field"><label>کلید/توکن <small class="dim">(فعلی: <span dir="ltr"><?= e($s['key'] ?: '—') ?></span>)</small></label><input class="inp" name="runner_key" dir="ltr" autocomplete="off"></div>
      <div class="field"><label>محدودیت زمان هر اجرا (میلی‌ثانیه)</label><input class="inp" type="number" name="runner_timeout_ms" dir="ltr" min="1000" max="10000" value="<?= (int) $s['timeout'] ?>"></div>
      <button class="btn primary" type="submit">💾 ذخیره</button>
    </form>
    <p class="help"><b>چرا بیرونی؟</b> کد کاربران هرگز روی این هاست اجرا نمی‌شود. Piston یا Judge0 را روی یک سرور جدا (با Docker) نصب کن؛ آن‌ها شبکه، حافظه و زمان را محدود می‌کنند.</p>
  </div></div>

  <div class="box"><div class="box-h">آزمایش اجرا <small dir="ltr">run --once</small></div><div class="box-b">
    <?= $f('test') ?>
      <div class="field"><label>زبان</label><select class="inp" name="lang"><?php foreach (Runner::LANGUAGES as $k => $l): ?><option value="<?= e($k) ?>" <?= $last['lang'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>کد</label><textarea class="inp tall" name="code" rows="5" dir="ltr" maxlength="3000"><?= e($last['code']) ?></textarea></div>
      <div class="field"><label>ورودی (stdin)</label><textarea class="inp" name="stdin" rows="2" dir="ltr" maxlength="1000"><?= e($last['stdin']) ?></textarea></div>
      <button class="btn" type="submit">▶️ اجرا</button>
    </form>
    <?php if ($result): ?>
      <div class="termbox" dir="ltr">
        <div class="<?= $result['exit_code'] === 0 && !$result['compile_error'] ? 'ok' : 'err-txt' ?>">exit: <?= (int) $result['exit_code'] ?><?= $result['timed_out'] ? ' (timeout)' : '' ?></div>
        <?php if ($result['compile_error']): ?><div class="err-txt"><?= e($result['compile_error']) ?></div><?php endif; ?>
        <pre><?= e($result['stdout']) ?></pre>
        <?php if (trim($result['stderr']) !== ''): ?><pre class="err-txt"><?= e($result['stderr']) ?></pre><?php endif; ?>
      </div>
    <?php endif; ?>
  </div></div>
</div>
