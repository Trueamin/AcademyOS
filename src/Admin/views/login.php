<?php use App\Core\Security; ?><!doctype html>
<html lang="fa" dir="rtl" data-theme="green">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>AcademyOS · ورود · <?= e($name) ?></title>
<link rel="stylesheet" href="../assets/css/terminal.css?v=ta3-<?= e(APP_VERSION) ?>">
</head>
<body class="login-body">
<div class="scanlines" aria-hidden="true"></div>
<main class="login">
  <div class="term-win">
    <div class="term-h" dir="ltr"><span class="dots"><i class="d r"></i><i class="d y"></i><i class="d g"></i></span><span class="ta-mark" dir="ltr"><svg class="ta-bat" aria-hidden="true" viewBox="0 0 120 52" width="46" height="20" fill="currentColor"><path d="M0 4 Q17 1 36 4 C32 12 41 16 53 15 L54 2 L58 9 H62 L66 2 L67 15 C79 16 88 12 84 4 Q103 1 120 4 Q100 10 101 29 Q87 23 85 36 Q70 28 60 51 Q50 28 35 36 Q33 23 19 29 Q20 10 0 4Z"/></svg><strong>AcademyOS</strong></span><span>tty1 — login</span></div>
    <pre class="boot" id="boot" dir="ltr" data-lines='<?= e(json_encode([
        'BIOS  AcademyOS v' . APP_VERSION . ' · crafted by Trueamin',
        '[  OK  ] Mounting /var/academy',
        '[  OK  ] Starting php-fpm ........ ' . PHP_VERSION,
        '[  OK  ] Connecting database ..... ready',
        '[  OK  ] Loading telegram-bot module',
        '[  OK  ] Security: CSRF · rate-limit · argon/bcrypt',
        '',
        'Welcome to ' . preg_replace('/[^\x20-\x7E]/', '', 'Programming Academy') . ' control panel',
    ], JSON_UNESCAPED_UNICODE)) ?>'></pre>
    <form method="post" class="login-form" id="loginForm" autocomplete="off">
      <?= Security::csrfField() ?>
      <div class="brand"><span class="logo">&gt;_</span><b><?= e($name) ?></b><small>پنل مدیریت</small></div>
      <?php if ($error): ?><div class="flash err"><span>✖</span> <?= e($error) ?></div><?php endif; ?>
      <label class="pl"><span class="ps" dir="ltr">login:</span>
        <input name="username" type="text" dir="ltr" required autofocus maxlength="40" autocomplete="username" spellcheck="false"></label>
      <label class="pl"><span class="ps" dir="ltr">password:</span>
        <input name="password" type="password" dir="ltr" required autocomplete="current-password"></label>
      <label class="pl"><span class="ps" dir="ltr">TOTP:</span><input name="otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" dir="ltr" placeholder="فقط اگر فعال است"></label>
      <button class="btn primary block" type="submit">ورود به سیستم ⏎</button>
      <p class="hint">تلاش‌های ناموفق محدود و ثبت می‌شوند.</p>
      <p class="hint" dir="ltr" style="opacity:.75;font-family:var(--mono);font-size:11px">AcademyOS · built by Trueamin</p>
    </form>
  </div>
</main>
<script src="../assets/js/admin.js?v=<?= e(APP_VERSION) ?>" defer></script>
</body>
</html>
