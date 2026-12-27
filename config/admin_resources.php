<?php
// Part 2 admin resources (merged by Resources::all()). Part 3 appends monetisation resources.
use App\Core\DB;

$status = ['published' => 'منتشر شده', 'draft' => 'پیش‌نویس'];
$langs = ['' => '—'] + \App\Services\Runner\Runner::LANGUAGES;

$jsonTests = function (array $v): array {
    if ($v['answer_type'] !== 'code') {
        return [];
    }
    $e = [];
    if (!isset(\App\Services\Runner\Runner::LANGUAGES[(string) $v['language']])) {
        $e[] = 'برای چالش کدنویسی، زبان را انتخاب کن.';
    }
    $tests = json_decode((string) $v['tests'], true);
    if (!is_array($tests) || !$tests || count($tests) > 10) {
        $e[] = 'تست‌ها باید آرایهٔ JSON با ۱ تا ۱۰ تست باشد.';
    }
    return $e;
};

return [
    'challenges' => [
        'title' => 'چالش‌ها', 'singular' => 'چالش', 'table' => 'challenges', 'icon' => '🏆', 'group' => 'practice',
        'order' => 't.id DESC', 'search' => ['title', 'slug', 'question'], 'filters' => ['type', 'status'],
        'list' => ['title', 'type', 'difficulty', 'answer_type', 'xp', 'status'],
        'fields' => [
            'slug' => ['label' => 'Slug', 'type' => 'text', 'required' => true, 'unique' => true, 'max' => 80, 'pattern' => '/^[a-z0-9-]+$/', 'ltr' => true],
            'title' => ['label' => 'عنوان', 'type' => 'text', 'required' => true, 'max' => 160],
            'type' => ['label' => 'نوع', 'type' => 'select', 'options' => ['daily' => 'روزانه', 'weekly' => 'هفتگی', 'algorithm' => 'الگوریتمی', 'logic' => 'منطقی', 'debug' => 'دیباگ', 'contest' => 'مسابقه']],
            'language' => ['label' => 'زبان', 'type' => 'select', 'options' => $langs],
            'difficulty' => ['label' => 'سختی (۱ تا ۵)', 'type' => 'int', 'min' => 1, 'max' => 5, 'default' => 2],
            'question' => ['label' => 'صورت چالش', 'type' => 'textarea', 'required' => true, 'max' => 3000, 'help' => 'قالب: **ضخیم** __کج__ `کد`'],
            'answer_type' => ['label' => 'نوع پاسخ', 'type' => 'select', 'options' => ['text' => 'متنی', 'mcq' => 'چندگزینه‌ای', 'code' => 'کد (اجرا با تست)']],
            'options' => ['label' => 'گزینه‌ها (هر خط یکی — چندگزینه‌ای)', 'type' => 'lines'],
            'answer' => ['label' => 'پاسخ', 'type' => 'textarea', 'max' => 1000, 'help' => 'متنی: هر پاسخ قابل‌قبول در یک خط · چندگزینه‌ای: شمارهٔ گزینه از ۱ · کد: خالی'],
            'starter_code' => ['label' => 'کد اولیه', 'type' => 'textarea', 'max' => 6000, 'ltr' => true],
            'tests' => ['label' => 'تست‌ها (JSON) — فقط نوع کد', 'type' => 'textarea', 'max' => 8000, 'ltr' => true],
            'hints' => ['label' => 'راهنمایی‌ها (هر خط یکی)', 'type' => 'lines'],
            'time_limit_sec' => ['label' => 'محدودیت زمان (ثانیه؛ ۰ = نامحدود)', 'type' => 'int', 'min' => 0, 'max' => 86400, 'default' => 0, 'help' => 'اگر تنظیم شود، پاسخ سریع‌تر امتیاز سرعت می‌گیرد و پاسخ دیرتر از مهلت حساب نمی‌شود.'],
            'xp' => ['label' => 'XP', 'type' => 'int', 'min' => 0, 'max' => 500, 'default' => 20],
            'starts_at' => ['label' => 'شروع (اختیاری)', 'type' => 'datetime'],
            'ends_at' => ['label' => 'پایان (اختیاری)', 'type' => 'datetime'],
            'contest_id' => ['label' => 'مسابقه (اختیاری)', 'type' => 'relation', 'table' => 'contests', 'label_sql' => 'title', 'nullable' => true],
            'status' => ['label' => 'وضعیت', 'type' => 'select', 'options' => $status, 'default' => 'published'],
        ],
        'validate' => function (array $v) use ($jsonTests): array {
            $e = $jsonTests($v);
            if ($v['answer_type'] === 'mcq') {
                $o = json_decode((string) $v['options'], true) ?: [];
                if (count($o) < 2 || (int) $v['answer'] < 1 || (int) $v['answer'] > count($o)) {
                    $e[] = 'چندگزینه‌ای: حداقل ۲ گزینه و شمارهٔ پاسخ معتبر لازم است.';
                }
            } elseif ($v['answer_type'] === 'text' && trim((string) $v['answer']) === '') {
                $e[] = 'پاسخ متنی الزامی است.';
            }
            if ($v['starts_at'] && $v['ends_at'] && strtotime((string) $v['ends_at']) <= strtotime((string) $v['starts_at'])) {
                $e[] = 'پایان باید بعد از شروع باشد.';
            }
            return $e;
        },
        'before_delete' => function (int $id): void {
            DB::exec('DELETE FROM challenge_submissions WHERE challenge_id = ?', [$id]);
        },
    ],
    'contests' => [
        'title' => 'مسابقه‌ها', 'singular' => 'مسابقه', 'table' => 'contests', 'icon' => '⏱', 'group' => 'practice',
        'order' => 't.starts_at DESC', 'search' => ['title'], 'filters' => ['status'],
        'list' => ['title', 'starts_at', 'ends_at', 'status'],
        'row_links' => [['چالش‌ها', 'challenges', 'contest_id']],
        'fields' => [
            'title' => ['label' => 'عنوان', 'type' => 'text', 'required' => true, 'max' => 160],
            'description' => ['label' => 'توضیحات', 'type' => 'textarea', 'max' => 2000],
            'starts_at' => ['label' => 'شروع', 'type' => 'datetime', 'required' => true],
            'ends_at' => ['label' => 'پایان', 'type' => 'datetime', 'required' => true],
            'status' => ['label' => 'وضعیت', 'type' => 'select', 'options' => ['draft' => 'پیش‌نویس', 'published' => 'منتشر شده', 'finished' => 'پایان‌یافته'], 'default' => 'draft', 'help' => 'فقط «منتشر شده» برای کاربران دیده می‌شود. چالش‌های مسابقه را با انتخاب همین مسابقه بساز.'],
        ],
        'validate' => fn(array $v): array => strtotime((string) $v['ends_at']) <= strtotime((string) $v['starts_at']) ? ['پایان باید بعد از شروع باشد.'] : [],
        'before_delete' => function (int $id): void {
            DB::exec('DELETE FROM challenge_submissions WHERE challenge_id IN (SELECT id FROM challenges WHERE contest_id = ?)', [$id]);
            DB::exec('DELETE FROM challenges WHERE contest_id = ?', [$id]);
        },
    ],
    'achievements' => [
        'title' => 'دستاوردها', 'singular' => 'دستاورد', 'table' => 'achievements', 'icon' => '🏅', 'group' => 'practice',
        'order' => 't.sort ASC, t.id ASC', 'search' => ['title', 'code'], 'filters' => ['metric'],
        'list' => ['icon', 'title', 'metric', 'threshold', 'xp_reward'],
        'fields' => [
            'code' => ['label' => 'کد یکتا', 'type' => 'text', 'required' => true, 'unique' => true, 'max' => 50, 'pattern' => '/^[a-z0-9-]+$/', 'ltr' => true],
            'title' => ['label' => 'عنوان', 'type' => 'text', 'required' => true, 'max' => 120],
            'description' => ['label' => 'توضیح', 'type' => 'text', 'max' => 300],
            'icon' => ['label' => 'آیکون', 'type' => 'text', 'max' => 16, 'default' => '🏅'],
            'metric' => ['label' => 'معیار', 'type' => 'select', 'options' => \App\Services\Events::METRICS],
            'threshold' => ['label' => 'حد نصاب', 'type' => 'int', 'min' => 1, 'max' => 1000000, 'default' => 1],
            'xp_reward' => ['label' => 'جایزهٔ XP', 'type' => 'int', 'min' => 0, 'max' => 5000, 'default' => 0],
            'sort' => ['label' => 'ترتیب', 'type' => 'int', 'default' => 0, 'min' => -100000, 'max' => 100000],
        ],
        'before_delete' => function (int $id): void {
            DB::exec('DELETE FROM user_achievements WHERE achievement_id = ?', [$id]);
        },
    ],
    'missions' => [
        'title' => 'ماموریت‌ها', 'singular' => 'ماموریت', 'table' => 'missions', 'icon' => '🎯', 'group' => 'practice',
        'order' => 't.type ASC, t.id ASC', 'search' => ['title', 'code'], 'filters' => ['type'],
        'list' => ['title', 'type', 'metric', 'target', 'xp_reward', 'is_active'],
        'fields' => [
            'code' => ['label' => 'کد یکتا', 'type' => 'text', 'required' => true, 'unique' => true, 'max' => 50, 'pattern' => '/^[a-z0-9-]+$/', 'ltr' => true],
            'title' => ['label' => 'عنوان', 'type' => 'text', 'required' => true, 'max' => 160],
            'type' => ['label' => 'دوره', 'type' => 'select', 'options' => ['daily' => 'روزانه', 'weekly' => 'هفتگی']],
            'metric' => ['label' => 'رویداد شمارش‌شونده', 'type' => 'select', 'options' => array_diff_key(\App\Services\Events::METRICS, ['streak' => 1, 'xp' => 1])],
            'target' => ['label' => 'هدف (تعداد)', 'type' => 'int', 'min' => 1, 'max' => 100000, 'default' => 1],
            'xp_reward' => ['label' => 'جایزهٔ XP', 'type' => 'int', 'min' => 0, 'max' => 5000, 'default' => 10],
            'is_active' => ['label' => 'فعال', 'type' => 'bool', 'default' => 1],
        ],
        'before_delete' => function (int $id): void {
            DB::exec('DELETE FROM user_missions WHERE mission_id = ?', [$id]);
        },
    ],
    'projects' => [
        'title' => 'پروژه‌ها', 'singular' => 'پروژه', 'table' => 'projects', 'icon' => '🛠', 'group' => 'projects',
        'order' => 't.sort ASC, t.id ASC', 'search' => ['title', 'slug'], 'filters' => ['path_id', 'status', 'min_level'],
        'list' => ['title', 'path_id', 'difficulty', 'min_level', 'xp_reward', 'status'],
        'row_links' => [['مراحل', 'project_steps', 'project_id']],
        'fields' => [
            'path_id' => ['label' => 'مسیر مرتبط', 'type' => 'relation', 'table' => 'paths', 'label_sql' => 'title', 'nullable' => true],
            'slug' => ['label' => 'Slug', 'type' => 'text', 'required' => true, 'unique' => true, 'max' => 80, 'pattern' => '/^[a-z0-9-]+$/', 'ltr' => true],
            'title' => ['label' => 'عنوان', 'type' => 'text', 'required' => true, 'max' => 160],
            'description' => ['label' => 'توضیحات', 'type' => 'textarea', 'max' => 3000],
            'skills_required' => ['label' => 'مهارت‌ها (هر خط یکی؛ پس از تأیید به پروفایل کاربر اضافه می‌شود)', 'type' => 'textarea', 'max' => 1500],
            'criteria' => ['label' => 'معیارهای ارزیابی (هر خط یکی)', 'type' => 'textarea', 'max' => 3000],
            'expected_output' => ['label' => 'خروجی مورد انتظار', 'type' => 'text', 'max' => 300],
            'difficulty' => ['label' => 'سختی (۱ تا ۵)', 'type' => 'int', 'min' => 1, 'max' => 5, 'default' => 2],
            'min_level' => ['label' => 'سطح', 'type' => 'select', 'options' => ['beginner' => 'مبتدی', 'intermediate' => 'متوسط', 'advanced' => 'پیشرفته']],
            'xp_reward' => ['label' => 'XP پس از تأیید', 'type' => 'int', 'min' => 0, 'max' => 5000, 'default' => 100],
            'sort' => ['label' => 'ترتیب', 'type' => 'int', 'default' => 0, 'min' => -100000, 'max' => 100000],
            'status' => ['label' => 'وضعیت', 'type' => 'select', 'options' => $status, 'default' => 'draft'],
        ],
        'before_delete' => function (int $id): void {
            DB::exec('DELETE FROM project_submissions WHERE user_project_id IN (SELECT id FROM user_projects WHERE project_id = ?)', [$id]);
            DB::exec('DELETE FROM user_projects WHERE project_id = ?', [$id]);
            DB::exec('DELETE FROM project_steps WHERE project_id = ?', [$id]);
        },
    ],
    'project_steps' => [
        'title' => 'مراحل پروژه', 'singular' => 'مرحله', 'table' => 'project_steps', 'icon' => '🪜', 'group' => 'projects',
        'order' => 't.project_id ASC, t.sort ASC, t.id ASC', 'search' => ['title'], 'filters' => ['project_id'],
        'list' => ['project_id', 'title', 'sort'],
        'fields' => [
            'project_id' => ['label' => 'پروژه', 'type' => 'relation', 'table' => 'projects', 'label_sql' => 'title', 'required' => true],
            'title' => ['label' => 'عنوان مرحله', 'type' => 'text', 'required' => true, 'max' => 160],
            'body' => ['label' => 'توضیح مرحله', 'type' => 'textarea', 'max' => 3000, 'help' => 'قالب: **ضخیم** __کج__ `کد`'],
            'sort' => ['label' => 'ترتیب', 'type' => 'int', 'default' => 0, 'min' => -100000, 'max' => 100000],
        ],
    ],
];
