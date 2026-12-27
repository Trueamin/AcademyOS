<?php
use App\Admin\App;
use App\Core\Security;
$f = fn(string $do) => '<form method="post" action="' . e(App::url('settings')) . '" class="form">' . Security::csrfField() . '<input type="hidden" name="do" value="' . $do . '">';
?>
<div class="prompt" dir="ltr"><span class="ps">root@academy:/etc/academy$</span> <span class="cmd">nano settings.conf</span></div>

<div class="grid2">
  <div class="box"><div class="box-h">تنظیمات عمومی <small dir="ltr">[general]</small></div><div class="box-b">
    <?= $f('general') ?>
      <div class="field"><label>نام آکادمی (در ربات نمایش داده می‌شود)</label><input class="inp" name="academy_name" value="<?= e($s['academy_name']) ?>" maxlength="80"></div>
      <div class="field"><label>متن خوش‌آمدگویی سفارشی <small class="dim">(خالی = متن پیش‌فرض؛ قالب **ضخیم** __کج__ `کد`)</small></label><textarea class="inp tall" name="welcome_text" rows="5" maxlength="1500"><?= e($s['welcome_text']) ?></textarea></div>
      <div class="field"><label>حالت تعمیر (ربات برای کاربران غیرفعال می‌شود)</label><label class="switch"><input type="checkbox" name="maintenance" value="1" <?= $s['maintenance'] ? 'checked' : '' ?>><span class="sl"></span></label></div>
      <button class="btn primary" type="submit">💾 ذخیره</button>
    </form>
  </div></div>

  <div class="box"><div class="box-h">ربات تلگرام <small dir="ltr">[telegram]</small></div><div class="box-b">
    <?= $f('bot') ?>
      <div class="field"><label>توکن ربات <small class="dim">(فعلی: <span dir="ltr"><?= e($s['bot_token'] ?: 'تنظیم نشده') ?></span> — برای تغییر، توکن جدید را وارد کن)</small></label>
        <input class="inp" name="bot_token" dir="ltr" placeholder="123456789:AA…" autocomplete="off" spellcheck="false"></div>
      <div class="field"><label>آیدی عددی تلگرام ادمین‌ها برای اعلان‌ها <small class="dim">(با کاما جدا کن)</small></label><input class="inp" name="notify_ids" dir="ltr" value="<?= e($s['notify_ids']) ?>"></div>
      <button class="btn primary" type="submit">💾 ذخیره و تأیید توکن</button>
      <p class="help">توکن در دیتابیس با AES-256-GCM رمز می‌شود و هرگز به‌صورت کامل نمایش داده نمی‌شود.</p>
    </form>
    <hr class="sep">
    <div class="kv"><span>Webhook URL</span><b dir="ltr"><?= e($s['webhook_url']) ?></b></div>
    <div class="btn-row">
      <?= $f('webhook_set') ?><button class="btn primary" type="submit">🔗 تنظیم Webhook + منوی دستورها</button></form>
      <?= $f('webhook_delete') ?><button class="btn danger" type="submit">حذف Webhook</button></form>
      <a class="btn ghost" href="<?= e(App::url('settings', ['check' => 1])) ?>">🔍 بررسی وضعیت</a>
    </div>
    <?php if ($webhook): $w = $webhook['result'] ?? []; ?>
      <div class="termbox" dir="ltr">
        <div class="ok">bot: @<?= e($me['result']['username'] ?? '?') ?> (<?= e($me['result']['first_name'] ?? '') ?>)</div>
        <div>url: <?= e($w['url'] ?? '(none)') ?></div>
        <div>pending_updates: <?= (int) ($w['pending_update_count'] ?? 0) ?></div>
        <?php if (!empty($w['last_error_message'])): ?><div class="err-txt">last_error: <?= e($w['last_error_message']) ?> (<?= e(jdate((int) ($w['last_error_date'] ?? 0))) ?>)</div><?php else: ?><div class="ok">last_error: none ✔</div><?php endif; ?>
      </div>
    <?php endif; ?>
  </div></div>
</div>

<div class="box"><div class="box-h">تغییر رمز عبور <small dir="ltr">passwd</small></div><div class="box-b">
  <?= $f('password') ?>
    <div class="fields">
      <div class="field"><label>رمز فعلی</label><input class="inp" type="password" name="current" dir="ltr" autocomplete="current-password" required></div>
      <div class="field"><label>رمز جدید (حداقل ۱۰ نویسه)</label><input class="inp" type="password" name="new" dir="ltr" minlength="10" autocomplete="new-password" required></div>
      <div class="field"><label>تکرار رمز جدید</label><input class="inp" type="password" name="confirm" dir="ltr" minlength="10" autocomplete="new-password" required></div>
    </div>
    <button class="btn primary" type="submit">تغییر رمز</button>
  </form>
</div></div>
