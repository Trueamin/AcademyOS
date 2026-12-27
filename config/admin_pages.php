<?php
// Custom admin pages: page => [roles, sidebar label, icon, handler(string $action)].  Part 3 appends more.
return [
    'shop' => [['owner','admin'], 'فروشگاه و پرداخت', '💎', [\App\Admin\Part3::class,'shop']],
    'reports' => [['owner','admin'], 'گزارش عملکرد', '📊', [\App\Admin\Part3::class,'reports']],
    'backups' => [['owner'], 'پشتیبان‌گیری', '📦', [\App\Admin\Part3::class,'backups']],
    'broadcasts' => [['owner','admin'], 'ارسال همگانی', '📣', [\App\Admin\Part3::class,'broadcasts']],
    'admins' => [['owner'], 'مدیران', '🔑', [\App\Admin\Accounts::class,'manage']],
    'account' => [['owner','admin','editor','support'], 'امنیت حساب و نشست‌ها', '🔐', [\App\Admin\Accounts::class,'account']],
    'reviews' => [['owner', 'admin', 'editor'], 'صف بازبینی پروژه‌ها', '📥', [\App\Admin\Part2::class, 'reviews']],
    'chreport' => [['owner', 'admin', 'editor'], 'گزارش چالش‌ها', '📈', [\App\Admin\Part2::class, 'challengeReport']],
    'ai' => [['owner', 'admin'], 'هوش مصنوعی', '🤖', [\App\Admin\Part2::class, 'ai']],
    'runner' => [['owner', 'admin'], 'اجرای کد (Runner)', '🧪', [\App\Admin\Part2::class, 'runner']],
];
