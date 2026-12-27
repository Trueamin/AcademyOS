<?php
use App\Admin\App;
use App\Core\Security;
$f = fn(string $do) => '<form method="post" action="' . e(App::url('ai')) . '" class="form">' . Security::csrfField() . '<input type="hidden" name="do" value="' . $do . '">';
$max = max(1, ...array_column($series, 'v'));
?>
<div class="prompt" dir="ltr"><span class="ps">root@academy:/etc/academy$</span> <span class="cmd">nano ai.conf</span></div>
<div class="page-h"><h1>🤖 مربی هوشمند (AI)</h1></div>

<div class="stats">
  <div class="stat"><div class="stat-k" dir="ltr">$ cat today</div><div class="stat-v"><?= fa_num((int) $today['r']) ?></div><div class="stat-l">پرسش امروز · <?= fa_num((int) $today['u']) ?> کاربر</div></div>
  <div class="stat"><div class="stat-k" dir="ltr">$ cat month</div><div class="stat-v"><?= fa_num((int) $tot['r']) ?></div><div class="stat-l">پرسش ۳۰ روز اخیر · <?= fa_num((int) $tot['u']) ?> کاربر</div></div>
  <div class="stat"><div class="stat-k" dir="ltr">$ cat tokens</div><div class="stat-v"><?= fa_num((int) round(($tot['ti'] + $tot['tout']) / 1000)) ?>k</div><div class="stat-l">توکن ورودی <?= fa_num((int) $tot['ti']) ?> · خروجی <?= fa_num((int) $tot['tout']) ?></div></div>
  <div class="stat"><div class="stat-k" dir="ltr">$ cat cost</div><div class="stat-v">$<?= e(number_format((float) $tot['cost'], 4)) ?></div><div class="stat-l">هزینهٔ تخمینی (طبق قیمت‌هایی که وارد کرده‌ای)</div></div>
</div>

<div class="box"><div class="box-h">مصرف ۳۰ روز اخیر <small dir="ltr">ai_usage</small></div><div class="box-b">
  <div class="bars" role="img" aria-label="ai usage">
    <?php foreach ($series as $pt): ?>
      <div class="bar-col" title="<?= e(jdate($pt['d'], false)) ?>: <?= (int) $pt['v'] ?>"><span class="bar-n"><?= (int) $pt['v'] ?></span><div class="bar" style="height:<?= max(3, (int) round($pt['v'] / $max * 100)) ?>%"></div><span class="bar-d"><?= e(substr(fa_num(jdate($pt['d'], false)), -2)) ?></span></div>
    <?php endforeach; ?>
  </div>
  <?php if ($top): ?><p class="help">پرمصرف‌ترین‌ها: <?php foreach ($top as $t): ?><a href="<?= e(App::url('users', ['a' => 'view', 'id' => $t['id']])) ?>"><?= e($t['display_name']) ?></a> (<?= (int) $t['r'] ?>) · <?php endforeach; ?></p><?php endif; ?>
</div></div>

<div class="box"><div class="box-h">اتصال به مدل <small dir="ltr">[provider]</small></div><div class="box-b">
  <?= $f('save') ?>
    <div class="fields">
      <div class="field"><label>مربی هوشمند فعال باشد</label><label class="switch"><input type="checkbox" name="ai_enabled" value="1" <?= $s['enabled'] ? 'checked' : '' ?>><span class="sl"></span></label></div>
      <div class="field"><label>نوع API</label><select class="inp" name="ai_provider"><option value="openai" <?= $s['provider'] === 'openai' ? 'selected' : '' ?>>OpenAI و سازگارها (OpenRouter، Together، سرور محلی…)</option><option value="anthropic" <?= $s['provider'] === 'anthropic' ? 'selected' : '' ?>>Anthropic (Claude)</option></select></div>
      <div class="field"><label>Base URL <small class="dim">(خالی = آدرس رسمی؛ برای OpenAI معمولاً با /v1 تمام می‌شود)</small></label><input class="inp" name="ai_base_url" dir="ltr" value="<?= e($s['base_url']) ?>" placeholder="https://api.openai.com/v1"></div>
      <div class="field"><label>نام مدل</label><input class="inp" name="ai_model" dir="ltr" value="<?= e($s['model']) ?>" maxlength="80" placeholder="gpt-4o-mini / claude-…"></div>
      <div class="field"><label>کلید API <small class="dim">(فعلی: <span dir="ltr"><?= e($s['key'] ?: 'تنظیم نشده') ?></span> — فقط برای تغییر وارد کن)</small></label><input class="inp" name="ai_api_key" dir="ltr" autocomplete="off" spellcheck="false" placeholder="sk-…"></div>
      <div class="field"><label>سقف پرسش روزانهٔ کاربر رایگان</label><input class="inp" type="number" name="ai_daily_limit" dir="ltr" min="0" max="1000" value="<?= (int) $s['limit'] ?>"><small class="help">کاربران دارای اشتراک، سقف پلن خود را می‌گیرند (در صورت بالاتر بودن).</small></div>
      <div class="field"><label>حداکثر طول ورودی (نویسه)</label><input class="inp" type="number" name="ai_max_input" dir="ltr" min="200" max="10000" value="<?= (int) $s['max_in'] ?>"></div>
      <div class="field"><label>حداکثر توکن پاسخ</label><input class="inp" type="number" name="ai_max_output_tokens" dir="ltr" min="100" max="4000" value="<?= (int) $s['max_out'] ?>"></div>
      <div class="field"><label>قیمت هر ۱ میلیون توکن ورودی (دلار)</label><input class="inp" name="ai_price_in" dir="ltr" value="<?= e($s['price_in']) ?>"></div>
      <div class="field"><label>قیمت هر ۱ میلیون توکن خروجی (دلار)</label><input class="inp" name="ai_price_out" dir="ltr" value="<?= e($s['price_out']) ?>"></div>
      <div class="field wide"><label>پرامپت سیستمی مربی <small class="dim">(خالی = پرامپت پیش‌فرض؛ قانون «اول سرنخ، بعد راه‌حل» جدا از این در کد اعمال می‌شود)</small></label>
        <textarea class="inp tall" name="ai_system_prompt" rows="8" maxlength="4000" dir="auto" placeholder="<?= e($s['default_prompt']) ?>"><?= e($s['prompt']) ?></textarea></div>
    </div>
    <button class="btn primary" type="submit">💾 ذخیره</button>
  </form>
  <hr class="sep">
  <div class="btn-row"><?= $f('test') ?><button class="btn" type="submit">🔌 تست اتصال (یک درخواست کوچک)</button></form></div>
  <p class="help">کلید با AES-256-GCM رمز می‌شود و هرگز کامل نمایش داده نمی‌شود. هر پرسش کاربر یک درخواست به ارائه‌دهنده است؛ سقف روزانه هزینه را محدود می‌کند.</p>
</div></div>
