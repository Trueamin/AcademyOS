<div class="prompt" dir="ltr"><span class="ps">$</span> cat error.log</div>
<div class="box">
  <div class="box-h">ERROR <?= e($title) ?></div>
  <div class="box-b"><p class="err-txt"><?= e($msg) ?></p><a class="btn" href="<?= e(\App\Admin\App::url('dashboard')) ?>">← بازگشت به داشبورد</a></div>
</div>
