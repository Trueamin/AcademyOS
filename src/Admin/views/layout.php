<?php
use App\Admin\App;
use App\Admin\Resources;
use App\Core\Security;

$resources = Resources::all();
$groups = Resources::menuGroups();
$role = App::role();
$academy = (string) \App\Core\Settings::get('academy_name', 'آکادمی برنامه‌نویسی');
$nav = static function (string $key, string $label, string $icon, bool $last = false) use ($page): string {
    $active = $page === $key ? ' active' : '';
    return '<a class="node' . ($last ? ' last' : '') . $active . '" href="' . e(App::url($key)) . '"><span class="br">' . ($last ? '└──' : '├──') . '</span><span class="ic">' . $icon . '</span> ' . e($label) . '</a>';
};
$flash = $_SESSION['flash'] ?? [];
unset($_SESSION['flash']);
?><!doctype html>
<html lang="fa" dir="rtl" data-theme="green">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="csrf" content="<?= e(Security::csrfToken()) ?>">
<title>AcademyOS · <?= e($title) ?> · <?= e($academy) ?></title>
<link rel="stylesheet" href="../assets/css/terminal.css?v=ta3-<?= e(APP_VERSION) ?>">
</head>
<body>
<div class="scanlines" aria-hidden="true"></div>

<header class="topbar">
  <span class="ta-mark" dir="ltr"><svg class="ta-bat" aria-hidden="true" viewBox="0 0 120 52" width="46" height="20" fill="currentColor"><path d="M0 4 Q17 1 36 4 C32 12 41 16 53 15 L54 2 L58 9 H62 L66 2 L67 15 C79 16 88 12 84 4 Q103 1 120 4 Q100 10 101 29 Q87 23 85 36 Q70 28 60 51 Q50 28 35 36 Q33 23 19 29 Q20 10 0 4Z"/></svg><strong>AcademyOS</strong></span>
  <div class="dots" aria-hidden="true"><i class="d r"></i><i class="d y"></i><i class="d g"></i></div>
  <button class="burger" id="burger" aria-label="menu">☰</button>
  <div class="ttl" dir="ltr"><span class="u"><?= e(App::$admin['username']) ?></span><span class="at">@</span><span class="h">academy</span><span class="col">:</span><span class="p">~/<?= e($page) ?></span><span class="dl">$</span><span class="cursor"></span></div>
  <div class="spacer"></div>
  <span class="clock" id="clock" dir="ltr" aria-hidden="true"></span>
  <div class="themes" role="group" aria-label="theme">
    <button class="th" data-theme="green" title="Matrix"></button>
    <button class="th" data-theme="amber" title="Amber"></button>
    <button class="th" data-theme="cyan" title="Cyan"></button>
    <button class="th" data-theme="dracula" title="Dracula"></button>
  </div>
  <button class="btn sm ghost" id="termBtn" aria-label="ترمینال" type="button" title="Ctrl + `">&gt;_ ترمینال</button>
  <form method="post" action="<?= e(App::url('logout')) ?>" class="inline"><?= Security::csrfField() ?><button class="btn sm danger" type="submit">خروج</button></form>
</header>

<div class="shell">
  <aside class="tree" id="tree">
    <div class="tree-h" dir="ltr">~/<?= e(preg_replace('/\s+/', '-', mb_strtolower($academy)) ?: 'academy') ?></div>
    <nav>
      <?= $nav('dashboard', 'داشبورد', '▣') ?>
      <?php if (in_array($role, ['owner', 'admin', 'support'], true)): ?><?= $nav('users', 'کاربران', '👥') ?><?php endif; ?>
      <?php foreach ($groups as $gk => $gl):
          $items = array_filter($resources, fn($r) => ($r['group'] ?? '') === $gk);
          if (!$items || !in_array($role, ['owner', 'admin', 'editor'], true)) { continue; } ?>
        <div class="folder"><span class="br">├──</span> <?= e($gl) ?>/</div>
        <div class="sub">
          <?php $i = 0; $n = count($items); foreach ($items as $k => $r): $i++; ?>
            <?= $nav($k, $r['title'], $r['icon'], $i === $n) ?>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
      <?php foreach (App::extraPages() as $xk => [$xroles, $xlabel, $xicon]): if (in_array($role, $xroles, true)): ?>
        <?= $nav($xk, $xlabel, $xicon) ?>
      <?php endif; endforeach; ?>
      <?php if (in_array($role, ['owner', 'admin'], true)): ?>
        <?= $nav('logs', 'لاگ‌ها و ممیزی', '📜') ?>
        <?= $nav('settings', 'تنظیمات', '⚙', true) ?>
      <?php endif; ?>
    </nav>
    <div class="tree-f" dir="ltr">v<?= e(APP_VERSION) ?></div>
  </aside>

  <main class="main">
    <?php foreach ($flash as [$t, $m]): ?>
      <div class="flash <?= $t === 'ok' ? 'ok' : 'err' ?>" role="status"><span><?= $t === 'ok' ? '✔' : '✖' ?></span> <?= e($m) ?></div>
    <?php endforeach; ?>
    <?= $content ?>
  </main>
</div>

<footer class="statusbar" dir="ltr">
  <span class="seg g">● main</span>
  <span class="seg">PHP <?= e(PHP_VERSION) ?></span>
  <span class="seg">role: <?= e($role) ?></span>
  <span class="seg grow"></span>
  <span class="seg">UTF-8 · Vazir</span><span class="seg">by Trueamin</span>
</footer>

<section class="termdrawer" id="term" hidden aria-label="terminal">
  <div class="term-h" dir="ltr"><span>AcademyOS — academy-shell · by Trueamin</span><button type="button" id="termClose" class="x">✕</button></div>
  <div class="term-out" id="termOut" dir="ltr"></div>
  <form class="term-in" id="termForm" dir="ltr" autocomplete="off">
    <span class="ps"><?= e(App::$admin['username']) ?>@academy:~$</span>
    <input type="text" id="termInput" spellcheck="false" autocapitalize="off" autocomplete="off" aria-label="command">
  </form>
</section>

<script src="../assets/js/admin.js?v=<?= e(APP_VERSION) ?>" defer></script>
</body>
</html>
