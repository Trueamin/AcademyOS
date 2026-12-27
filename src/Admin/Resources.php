<?php
declare(strict_types=1);

namespace App\Admin;

use App\Core\DB;

/**
 * Declarative CRUD resources for the admin panel.
 * Adding a new managed table (Part 2/3) = adding one entry here + a sidebar group in menu().
 *
 * Field types: text | textarea | int | bool | select | relation | lines (JSON array from one-per-line text)
 *              | blocks (lesson content editor) | url
 */
final class Resources
{
    private const LEVELS = ['beginner' => 'مبتدی', 'intermediate' => 'متوسط', 'advanced' => 'پیشرفته'];
    private const STATUS = ['published' => 'منتشر شده', 'draft' => 'پیش‌نویس'];

    public static function all(): array
    {
        $r = [
            'paths' => [
                'title' => 'مسیرهای یادگیری', 'singular' => 'مسیر', 'table' => 'paths', 'icon' => '🗺', 'group' => 'content',
                'order' => 't.sort ASC, t.id ASC', 'search' => ['title', 'slug'], 'filters' => ['status', 'category'],
                'list' => ['icon', 'title', 'slug', 'category', 'level_from', 'is_free', 'status'],
                'row_links' => [['فصل‌ها', 'chapters', 'path_id']],
                'fields' => [
                    'title' => ['label' => 'عنوان', 'type' => 'text', 'required' => true, 'max' => 120],
                    'slug' => ['label' => 'Slug (انگلیسی)', 'type' => 'text', 'required' => true, 'unique' => true, 'max' => 60, 'pattern' => '/^[a-z0-9-]+$/', 'ltr' => true, 'help' => 'فقط حروف کوچک انگلیسی، عدد و خط تیره'],
                    'subtitle' => ['label' => 'زیرعنوان', 'type' => 'text', 'max' => 200],
                    'icon' => ['label' => 'آیکون (ایموجی)', 'type' => 'text', 'max' => 16, 'default' => '📘'],
                    'category' => ['label' => 'دسته', 'type' => 'select', 'options' => ['language' => 'زبان برنامه‌نویسی', 'web' => 'وب', 'data' => 'داده و AI', 'security' => 'امنیت', 'tools' => 'ابزارها', 'track' => 'مسیر ترکیبی']],
                    'level_from' => ['label' => 'سطح شروع', 'type' => 'select', 'options' => self::LEVELS],
                    'is_free' => ['label' => 'رایگان باشد', 'type' => 'bool', 'default' => 1],
                    'price' => ['label' => 'قیمت (تومان) برای مسیر پولی', 'type' => 'int', 'min' => 0, 'max' => 100000000, 'default' => 0],
                    'sort' => ['label' => 'ترتیب نمایش', 'type' => 'int', 'default' => 0, 'min' => -100000, 'max' => 100000],
                    'status' => ['label' => 'وضعیت', 'type' => 'select', 'options' => self::STATUS, 'default' => 'draft', 'help' => 'مسیر فقط وقتی به کاربر نشان داده می‌شود که «منتشر شده» باشد و حداقل یک درس منتشرشده داشته باشد.'],
                    'description' => ['label' => 'توضیحات', 'type' => 'textarea', 'max' => 3000],
                ],
                'before_delete' => fn(int $id) => self::deletePath($id),
            ],
            'chapters' => [
                'title' => 'فصل‌ها', 'singular' => 'فصل', 'table' => 'chapters', 'icon' => '📑', 'group' => 'content',
                'order' => 't.path_id ASC, t.stage ASC, t.sort ASC, t.id ASC', 'search' => ['title'], 'filters' => ['path_id', 'status', 'level'],
                'list' => ['path_id', 'stage', 'title', 'level', 'sort', 'status'],
                'row_links' => [['درس‌ها', 'lessons', 'chapter_id']],
                'fields' => [
                    'path_id' => ['label' => 'مسیر', 'type' => 'relation', 'table' => 'paths', 'label_sql' => 'title', 'required' => true],
                    'stage' => ['label' => 'مرحله', 'type' => 'int', 'min' => 1, 'max' => 50, 'default' => 1],
                    'title' => ['label' => 'عنوان فصل', 'type' => 'text', 'required' => true, 'max' => 140],
                    'description' => ['label' => 'توضیح کوتاه', 'type' => 'text', 'max' => 300],
                    'level' => ['label' => 'سطح فصل', 'type' => 'select', 'options' => self::LEVELS, 'help' => 'کاربران متوسط/پیشرفته از فصل‌های هم‌سطح خودشان شروع می‌کنند.'],
                    'sort' => ['label' => 'ترتیب', 'type' => 'int', 'default' => 0, 'min' => -100000, 'max' => 100000],
                    'status' => ['label' => 'وضعیت', 'type' => 'select', 'options' => self::STATUS, 'default' => 'published'],
                ],
                'before_delete' => fn(int $id) => self::deleteChapter($id),
            ],
            'lessons' => [
                'title' => 'درس‌ها', 'singular' => 'درس', 'table' => 'lessons', 'icon' => '📖', 'group' => 'content',
                'order' => 't.chapter_id ASC, t.sort ASC, t.id ASC', 'search' => ['title', 'summary'], 'filters' => ['chapter_id', 'status'],
                'list' => ['chapter_id', 'title', 'est_minutes', 'xp_reward', 'sort', 'status'],
                'row_links' => [['تمرین‌ها', 'exercises', 'lesson_id'], ['منابع', 'resources', 'lesson_id']],
                'fields' => [
                    'chapter_id' => ['label' => 'فصل', 'type' => 'relation', 'table' => 'chapters', 'label_sql' => "CONCAT((SELECT p.title FROM paths p WHERE p.id = x.path_id), ' › ', x.title)", 'required' => true],
                    'title' => ['label' => 'عنوان درس', 'type' => 'text', 'required' => true, 'max' => 160],
                    'summary' => ['label' => 'خلاصه', 'type' => 'text', 'max' => 300],
                    'concept_id' => ['label' => 'مفهوم اصلی (برای مرور هوشمند)', 'type' => 'relation', 'table' => 'concepts', 'label_sql' => 'title', 'nullable' => true],
                    'est_minutes' => ['label' => 'مدت (دقیقه)', 'type' => 'int', 'min' => 1, 'max' => 240, 'default' => 10],
                    'xp_reward' => ['label' => 'XP تکمیل درس', 'type' => 'int', 'min' => 0, 'max' => 1000, 'default' => 20],
                    'sort' => ['label' => 'ترتیب', 'type' => 'int', 'default' => 0, 'min' => -100000, 'max' => 100000],
                    'status' => ['label' => 'وضعیت', 'type' => 'select', 'options' => self::STATUS, 'default' => 'published'],
                    'blocks' => ['label' => 'محتوای درس', 'type' => 'blocks'],
                ],
                'before_delete' => fn(int $id) => self::deleteLesson($id),
            ],
            'exercises' => [
                'title' => 'تمرین‌ها و آزمون‌ها', 'singular' => 'تمرین', 'table' => 'exercises', 'icon' => '✍️', 'group' => 'content',
                'order' => 't.lesson_id ASC, t.sort ASC, t.id ASC', 'search' => ['question'], 'filters' => ['lesson_id', 'concept_id', 'type', 'status'],
                'list' => ['lesson_id', 'type', 'question', 'difficulty', 'xp', 'status'],
                'fields' => [
                    'lesson_id' => ['label' => 'درس', 'type' => 'relation', 'table' => 'lessons', 'label_sql' => 'title', 'nullable' => true, 'help' => 'اگر خالی بماند، تمرین در «بانک تمرین» قرار می‌گیرد و فقط برای تمرین‌های تقویتی (بر اساس مفهوم) استفاده می‌شود.'],
                    'concept_id' => ['label' => 'مفهوم', 'type' => 'relation', 'table' => 'concepts', 'label_sql' => 'title', 'nullable' => true, 'help' => 'برای تمرین تقویتی و مرور هوشمند ضروری است.'],
                    'type' => ['label' => 'نوع', 'type' => 'select', 'options' => ['mcq' => 'چندگزینه‌ای', 'tf' => 'درست/نادرست', 'short' => 'پاسخ کوتاه', 'code' => 'کدنویسی (اجرا با تست)', 'debug' => 'پیدا کردن باگ (اجرا با تست)']],
                    'question' => ['label' => 'صورت سؤال', 'type' => 'textarea', 'required' => true, 'max' => 3000, 'help' => 'قالب: **ضخیم**  __کج__  `کد`'],
                    'options' => ['label' => 'گزینه‌ها (هر خط یک گزینه — فقط چندگزینه‌ای)', 'type' => 'lines'],
                    'answer' => ['label' => 'پاسخ صحیح', 'type' => 'textarea', 'max' => 1000, 'help' => 'چندگزینه‌ای: شمارهٔ گزینهٔ درست (از ۱) · درست/نادرست: true یا false · پاسخ کوتاه: هر پاسخ قابل‌قبول در یک خط · کدنویسی/باگ: خالی بگذار (تست‌ها داوری می‌کنند)'],
                    'language' => ['label' => 'زبان (فقط کدنویسی/باگ)', 'type' => 'select', 'options' => ['' => '—'] + \App\Services\Runner\Runner::LANGUAGES],
                    'starter_code' => ['label' => 'کد اولیه (فقط کدنویسی/باگ؛ برای باگ، کد معیوب)', 'type' => 'textarea', 'max' => 6000, 'ltr' => true],
                    'tests' => ['label' => 'تست‌ها (JSON) — فقط کدنویسی/باگ', 'type' => 'textarea', 'max' => 8000, 'ltr' => true, 'help' => 'نمونه: [{"input":"2\\n3\\n","expected":"5"},{"input":"10\\n5\\n","expected":"15","hidden":true}] — حداکثر ۱۰ تست؛ تست‌های hidden به کاربر نمایش داده نمی‌شوند.'],
                    'explanation' => ['label' => 'توضیح پاسخ', 'type' => 'textarea', 'max' => 2000],
                    'hints' => ['label' => 'راهنمایی‌ها (هر خط یک راهنما، به ترتیب)', 'type' => 'lines'],
                    'difficulty' => ['label' => 'سختی (۱ تا ۵)', 'type' => 'int', 'min' => 1, 'max' => 5, 'default' => 2],
                    'xp' => ['label' => 'XP', 'type' => 'int', 'min' => 0, 'max' => 200, 'default' => 5],
                    'sort' => ['label' => 'ترتیب', 'type' => 'int', 'default' => 0, 'min' => -100000, 'max' => 100000],
                    'status' => ['label' => 'وضعیت', 'type' => 'select', 'options' => self::STATUS, 'default' => 'published'],
                ],
                'before_delete' => function (int $id): void {
                    DB::exec('DELETE FROM exercise_attempts WHERE exercise_id = ?', [$id]);
                },
                'validate' => function (array $v): array {
                    $e = [];
                    if (in_array($v['type'], ['code', 'debug'], true)) {
                        if (!isset(\App\Services\Runner\Runner::LANGUAGES[(string) $v['language']])) {
                            $e[] = 'برای تمرین کدنویسی/باگ، زبان را انتخاب کن.';
                        }
                        $tests = json_decode((string) $v['tests'], true);
                        if (!is_array($tests) || !$tests || count($tests) > 10) {
                            $e[] = 'تست‌ها باید یک آرایهٔ JSON با ۱ تا ۱۰ تست باشد.';
                        } else {
                            foreach ($tests as $i => $t) {
                                if (!is_array($t) || !isset($t['expected']) || !is_string($t['expected']) || (isset($t['input']) && !is_string($t['input']))) {
                                    $e[] = 'تست ' . ($i + 1) . ': هر تست باید expected (رشته) و در صورت نیاز input (رشته) داشته باشد.';
                                    break;
                                }
                            }
                        }
                        return $e;
                    }
                    if (trim((string) $v['answer']) === '') {
                        $e[] = 'پاسخ صحیح الزامی است.';
                    }
                    if ($v['type'] === 'mcq') {
                        $opts = json_decode((string) $v['options'], true) ?: [];
                        $ans = (int) $v['answer'];
                        if (count($opts) < 2) {
                            $e[] = 'سؤال چندگزینه‌ای حداقل ۲ گزینه می‌خواهد.';
                        } elseif ($ans < 1 || $ans > count($opts)) {
                            $e[] = 'شمارهٔ پاسخ صحیح باید بین ۱ و ' . count($opts) . ' باشد.';
                        }
                    } elseif ($v['type'] === 'tf' && !in_array(strtolower(trim((string) $v['answer'])), ['true', 'false'], true)) {
                        $e[] = 'برای درست/نادرست، پاسخ باید true یا false باشد.';
                    }
                    return $e;
                },
            ],
            'concepts' => [
                'title' => 'مفاهیم (برای مرور هوشمند)', 'singular' => 'مفهوم', 'table' => 'concepts', 'icon' => '🧠', 'group' => 'content',
                'order' => 't.path_id ASC, t.id ASC', 'search' => ['title', 'slug'], 'filters' => ['path_id'],
                'list' => ['path_id', 'title', 'slug'],
                'fields' => [
                    'path_id' => ['label' => 'مسیر', 'type' => 'relation', 'table' => 'paths', 'label_sql' => 'title', 'nullable' => true],
                    'slug' => ['label' => 'Slug', 'type' => 'text', 'required' => true, 'unique' => true, 'max' => 80, 'pattern' => '/^[a-z0-9-]+$/', 'ltr' => true],
                    'title' => ['label' => 'عنوان مفهوم', 'type' => 'text', 'required' => true, 'max' => 140],
                    'description' => ['label' => 'توضیح', 'type' => 'text', 'max' => 300],
                ],
                'before_delete' => function (int $id): void {
                    DB::exec('UPDATE lessons SET concept_id = NULL WHERE concept_id = ?', [$id]);
                    DB::exec('UPDATE exercises SET concept_id = NULL WHERE concept_id = ?', [$id]);
                    DB::exec('DELETE FROM user_concepts WHERE concept_id = ?', [$id]);
                },
            ],
            'resources' => [
                'title' => 'منابع تکمیلی درس‌ها', 'singular' => 'منبع', 'table' => 'lesson_resources', 'icon' => '📎', 'group' => 'content',
                'order' => 't.lesson_id ASC, t.sort ASC, t.id ASC', 'search' => ['title', 'url'], 'filters' => ['lesson_id', 'type'],
                'list' => ['lesson_id', 'title', 'type', 'url'],
                'fields' => [
                    'lesson_id' => ['label' => 'درس', 'type' => 'relation', 'table' => 'lessons', 'label_sql' => 'title', 'required' => true],
                    'title' => ['label' => 'عنوان', 'type' => 'text', 'required' => true, 'max' => 160],
                    'url' => ['label' => 'آدرس (https://...)', 'type' => 'url', 'required' => true, 'max' => 500, 'ltr' => true],
                    'type' => ['label' => 'نوع', 'type' => 'select', 'options' => ['article' => 'مقاله', 'video' => 'ویدئو', 'docs' => 'مستندات', 'file' => 'فایل', 'tool' => 'ابزار']],
                    'sort' => ['label' => 'ترتیب', 'type' => 'int', 'default' => 0, 'min' => -100000, 'max' => 100000],
                ],
            ],
            'placement' => [
                'title' => 'سؤالات آزمون تعیین سطح', 'singular' => 'سؤال', 'table' => 'placement_questions', 'icon' => '🎯', 'group' => 'content',
                'order' => 't.difficulty ASC, t.id ASC', 'search' => ['question', 'topic'], 'filters' => ['difficulty', 'status'],
                'list' => ['topic', 'question', 'difficulty', 'status'],
                'fields' => [
                    'topic' => ['label' => 'موضوع (basics/logic/python/web/js/php/sql/tools/…)', 'type' => 'text', 'required' => true, 'max' => 40, 'ltr' => true, 'default' => 'basics'],
                    'question' => ['label' => 'سؤال', 'type' => 'textarea', 'required' => true, 'max' => 2000],
                    'options' => ['label' => 'گزینه‌ها (هر خط یکی، ۲ تا ۶ گزینه)', 'type' => 'lines', 'required' => true],
                    'answer' => ['label' => 'شمارهٔ گزینهٔ درست (از ۱)', 'type' => 'int', 'min' => 1, 'max' => 6, 'default' => 1],
                    'explanation' => ['label' => 'توضیح', 'type' => 'text', 'max' => 400],
                    'difficulty' => ['label' => 'سختی', 'type' => 'select', 'options' => ['1' => '۱ — آسان', '2' => '۲ — متوسط', '3' => '۳ — سخت']],
                    'status' => ['label' => 'وضعیت', 'type' => 'select', 'options' => self::STATUS, 'default' => 'published'],
                ],
                'validate' => function (array $v): array {
                    $n = count(json_decode((string) $v['options'], true) ?: []);
                    return $n < 2 || $n > 6 ? ['تعداد گزینه‌ها باید بین ۲ و ۶ باشد.'] : ((int) $v['answer'] > $n ? ['شمارهٔ پاسخ از تعداد گزینه‌ها بیشتر است.'] : []);
                },
            ],
        ];
        // Additional learning & commerce resources are documented in docs/ARCHITECTURE.md
        if (is_file(APP_ROOT . '/config/admin_resources.php')) {
            $r = array_merge($r, (array) require APP_ROOT . '/config/admin_resources.php');
        }
        return $r;
    }

    /** Sidebar groups: key => [label, [pages...]] — 'content' pages come from resources with that group. */
    public static function menuGroups(): array
    {
        $groups = ['content' => '📚 محتوا'];
        if (is_file(APP_ROOT . '/config/admin_groups.php')) {
            $groups += (array) require APP_ROOT . '/config/admin_groups.php';
        }
        return $groups;
    }

    /* ---------------- cascading deletes ---------------- */

    private static function deleteLesson(int $id): void
    {
        DB::exec('DELETE FROM lesson_resources WHERE lesson_id = ?', [$id]);
        DB::exec('DELETE FROM exercise_attempts WHERE lesson_id = ?', [$id]);
        DB::exec('DELETE FROM exercises WHERE lesson_id = ?', [$id]);
        DB::exec('DELETE FROM user_lessons WHERE lesson_id = ?', [$id]);
        DB::exec('UPDATE user_paths SET current_lesson_id = NULL WHERE current_lesson_id = ?', [$id]);
    }

    private static function deleteChapter(int $id): void
    {
        foreach (DB::col('SELECT id FROM lessons WHERE chapter_id = ?', [$id]) as $lid) {
            self::deleteLesson((int) $lid);
        }
        DB::exec('DELETE FROM lessons WHERE chapter_id = ?', [$id]);
    }

    private static function deletePath(int $id): void
    {
        if (DB::val("SELECT 1 FROM transactions WHERE kind='path' AND item_id=? LIMIT 1",[$id]) || DB::val('SELECT 1 FROM user_path_access WHERE path_id=? LIMIT 1',[$id])) throw new \DomainException('مسیر دارای سابقه خرید یا دسترسی است و قابل حذف نیست.');
        foreach (DB::col('SELECT id FROM chapters WHERE path_id = ?', [$id]) as $cid) {
            self::deleteChapter((int) $cid);
        }
        DB::exec('DELETE FROM chapters WHERE path_id = ?', [$id]);
        DB::exec('DELETE FROM user_paths WHERE path_id = ?', [$id]);
        DB::exec('DELETE FROM user_path_access WHERE path_id = ?', [$id]);
        DB::exec('UPDATE concepts SET path_id = NULL WHERE path_id = ?', [$id]);
    }
}
