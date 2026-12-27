<?php
use App\Admin\App;
use App\Core\Security;
?>
<div class="prompt" dir="ltr"><span class="ps">admin@academy:~/reviews$</span> <span class="cmd">ls <?= e($st) ?>/</span></div>
<div class="page-h"><h1>📥 صف بازبینی پروژه‌ها</h1>
  <div class="btn-row"><a class="btn <?= $st === 'pending' ? 'primary' : 'ghost' ?>" href="<?= e(App::url('reviews')) ?>">منتظر بازبینی (<?= (int) $counts['pending'] ?>)</a><a class="btn <?= $st === 'reviewed' ? 'primary' : 'ghost' ?>" href="<?= e(App::url('reviews', ['st' => 'reviewed'])) ?>">بازبینی‌شده (<?= (int) $counts['reviewed'] ?>)</a></div></div>

<?php if (!$rows): ?><div class="box"><div class="box-b dim">موردی نیست ✨</div></div><?php endif; ?>
<?php foreach ($rows as $r):
    $isRepo = $r['kind'] === 'github' && preg_match('~^https://github\.com/[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$~', (string) $r['content']); ?>
  <div class="box"><div class="box-h"><?= e($r['project']) ?> <small>— <?= e($r['display_name']) ?><?= $r['username'] ? ' (@' . e($r['username']) . ')' : '' ?> · <?= e(time_ago($r['created_at'])) ?> · #<?= (int) $r['id'] ?></small></div><div class="box-b">
    <div class="kv"><span>نوع</span><b><?= ['github' => 'لینک GitHub', 'file' => 'فایل', 'code' => 'کد متنی', 'text' => 'متن'][$r['kind']] ?? e($r['kind']) ?></b></div>
    <?php if ($isRepo): ?>
      <div class="kv"><span>مخزن</span><b dir="ltr"><a href="<?= e($r['content']) ?>" target="_blank" rel="noopener noreferrer"><?= e($r['content']) ?></a></b></div>
    <?php elseif ($r['kind'] === 'file'): ?>
      <div class="kv"><span>فایل</span><b dir="ltr"><?= e($r['content']) ?> — <a href="<?= e(App::url('reviews', ['a' => 'file', 'id' => $r['id']])) ?>">دانلود</a></b></div>
    <?php else: ?>
      <div class="termbox" dir="ltr"><pre><?= e(mb_substr((string) $r['content'], 0, 6000)) ?></pre></div>
    <?php endif; ?>
    <details class="help"><summary>معیارهای ارزیابی</summary><div><?= nl2br(e((string) $r['criteria'])) ?></div></details>
    <?php if ($r['ai_feedback']): ?><details class="help" open><summary>🤖 بازخورد اولیهٔ AI (راهنما، نه حکم نهایی)</summary><div><?= nl2br(e((string) $r['ai_feedback'])) ?></div></details><?php endif; ?>
    <?php if ($r['status'] === 'reviewed'): ?>
      <div class="kv"><span>نمره</span><b><?= (int) $r['score'] ?></b></div><div class="kv"><span>یادداشت</span><b><?= e((string) $r['reviewer_note']) ?></b></div>
    <?php else: ?>
      <form method="post" action="<?= e(App::url('reviews')) ?>" class="form"><?= Security::csrfField() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="st" value="<?= e($st) ?>">
        <div class="fields">
          <div class="field"><label>نمره (۰ تا ۱۰۰؛ تأیید از ۶۰)</label><input class="inp" type="number" name="score" min="0" max="100" value="80" dir="ltr" required></div>
          <div class="field wide"><label>بازخورد برای کاربر (ارسال می‌شود)</label><textarea class="inp tall" name="note" rows="3" maxlength="1500" dir="auto"></textarea></div>
        </div>
        <div class="btn-row"><button class="btn primary" name="decision" value="approve" type="submit">✅ تأیید پروژه</button><button class="btn danger" name="decision" value="changes" type="submit">🛠 نیاز به اصلاح</button></div>
      </form>
    <?php endif; ?>
  </div></div>
<?php endforeach; ?>
