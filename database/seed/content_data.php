<?php
require_once __DIR__ . '/_helpers.php';

/** SQL + Git/GitHub starter content. */
return [
    [
        'path' => 'sql',
        'concepts' => [
            'sql-select' => ['SELECT و WHERE', 'خواندن و فیلتر داده'],
            'sql-write' => ['INSERT / UPDATE / DELETE', 'تغییر داده‌ها'],
        ],
        'chapters' => [
            CHAPTER('پرس‌وجو و تغییر داده', 'SQL پایه', 'beginner', 1, [
                LESSON('خواندن داده با SELECT', 'SELECT، WHERE، ORDER BY و LIMIT', 12, 25, [
                    T('پایگاه داده داده‌ها را در **جدول‌ها** ذخیره می‌کند؛ هر جدول ستون (فیلد) و ردیف (رکورد) دارد. با `SELECT` از جدول می‌خوانیم و با `WHERE` ردیف‌ها را فیلتر می‌کنیم.'),
                    CODE('sql', <<<'CODE'
SELECT name, age
FROM students
WHERE age >= 18
ORDER BY age DESC
LIMIT 5;
CODE, [
                        '`SELECT name, age` فقط این دو ستون را می‌خواهد؛ `SELECT *` همهٔ ستون‌ها را می‌آورد.',
                        '`FROM students` نام جدول است.',
                        '`WHERE age >= 18` فقط ردیف‌هایی را نگه می‌دارد که شرط را دارند.',
                        '`ORDER BY age DESC` نتیجه را از بزرگ به کوچک مرتب می‌کند (`ASC` برعکس).',
                        '`LIMIT 5` فقط ۵ ردیف اول را برمی‌گرداند.',
                    ]),
                    TIP('دستورات SQL به حروف بزرگ و کوچک حساس نیستند، ولی نوشتن کلمات کلیدی با حروف بزرگ خوانایی را بیشتر می‌کند.'),
                ], [
                    MCQ('کدام دستور برای **خواندن** داده از جدول استفاده می‌شود؟', ['GET', 'SELECT', 'READ', 'FETCH'], 2, '`SELECT` دستور اصلی پرس‌وجوست.', 'sql-select', 1),
                    MCQ('کدام بخش ردیف‌ها را **فیلتر** می‌کند؟', ['ORDER BY', 'LIMIT', 'WHERE', 'FROM'], 3, '`WHERE` شرط انتخاب ردیف‌ها را مشخص می‌کند.', 'sql-select', 1),
                    SHORT('کدام کلمهٔ کلیدی نتیجه را از بزرگ به کوچک مرتب می‌کند؟ (فقط یک کلمه)', ['DESC', 'desc'], '`ORDER BY ستون DESC` ترتیب نزولی می‌دهد.', 'sql-select', 2),
                ], 'sql-select'),
                LESSON('تغییر داده: INSERT، UPDATE، DELETE', 'افزودن، ویرایش و حذف رکورد', 12, 30, [
                    T('سه دستور اصلی تغییر داده: `INSERT` برای افزودن، `UPDATE` برای ویرایش و `DELETE` برای حذف ردیف.'),
                    CODE('sql', <<<'CODE'
INSERT INTO students (name, age) VALUES ('Sara', 19);

UPDATE students SET age = 20 WHERE name = 'Sara';

DELETE FROM students WHERE name = 'Sara';
CODE, [
                        '`INSERT INTO` ردیف جدیدی با مقدارهای داده‌شده به جدول اضافه می‌کند.',
                        '`UPDATE ... SET` مقدار ستون را تغییر می‌دهد.',
                        '`DELETE FROM` ردیف‌های مطابق شرط را حذف می‌کند.',
                    ]),
                    WARN('اگر در `UPDATE` یا `DELETE` شرط `WHERE` را فراموش کنی، **همهٔ ردیف‌های جدول** تغییر می‌کنند یا پاک می‌شوند!'),
                    WARN('هرگز مقدارهای ورودی کاربر را مستقیم داخل رشتهٔ SQL نچسبان؛ از **prepared statement** استفاده کن تا SQL Injection رخ ندهد.'),
                ], [
                    MCQ('اگر در دستور DELETE بخش WHERE را ننویسیم چه می‌شود؟', ['خطا می‌دهد', 'هیچ ردیفی حذف نمی‌شود', 'همهٔ ردیف‌ها حذف می‌شوند', 'فقط ردیف آخر حذف می‌شود'], 3, 'بدون WHERE شرطی برای محدودسازی وجود ندارد.', 'sql-write', 2),
                    MCQ('کدام دستور برای ویرایش مقدار یک ستون است؟', ['MODIFY', 'CHANGE', 'UPDATE', 'ALTER ROW'], 3, '`UPDATE جدول SET ستون = مقدار WHERE شرط`.', 'sql-write', 1),
                    TF('برای جلوگیری از SQL Injection باید از prepared statement استفاده کرد.', true, 'داده جدا از دستور ارسال می‌شود و به‌عنوان کد اجرا نخواهد شد.', 'sql-write', 2),
                ], 'sql-write'),
            ]),
        ],
    ],

    [
        'path' => 'git-github',
        'concepts' => [
            'git-basics' => ['مبانی Git', 'init، add، commit و status'],
            'git-branches' => ['شاخه‌ها و GitHub', 'branch، merge، push و pull'],
        ],
        'chapters' => [
            CHAPTER('Git از صفر', 'مدیریت نسخه و همکاری', 'beginner', 1, [
                LESSON('Git چیست؟ init، add، commit', 'اولین ریپازیتوری و اولین commit', 12, 25, [
                    T('**Git** تاریخچهٔ تغییرات پروژه را نگه می‌دارد تا بتوانی به هر نسخه برگردی و تیمی کار کنی. هر نسخهٔ ذخیره‌شده یک **commit** است.'),
                    CODE('bash', <<<'CODE'
git init
git status
git add index.html
git commit -m "اضافه کردن صفحه اصلی"
git log --oneline
CODE, [
                        '`git init` پوشهٔ فعلی را به یک ریپازیتوری Git تبدیل می‌کند.',
                        '`git status` نشان می‌دهد کدام فایل‌ها تغییر کرده‌اند.',
                        '`git add` فایل را به **staging area** می‌برد؛ یعنی آمادهٔ ذخیره در commit بعدی.',
                        '`git commit -m` تغییرات staged را با یک پیام ذخیره می‌کند.',
                        '`git log --oneline` تاریخچه را در یک خط برای هر commit نشان می‌دهد.',
                    ]),
                    TIP('پیام commit را کوتاه و گویا بنویس: «چه کاری انجام شد»، نه «تغییرات».'),
                ], [
                    MCQ('کدام دستور یک ریپازیتوری جدید می‌سازد؟', ['git start', 'git init', 'git new', 'git create'], 2, '`git init` پوشهٔ مخفی `.git` را می‌سازد.', 'git-basics', 1),
                    MCQ('ترتیب درست ذخیرهٔ تغییرات کدام است؟', ['commit → add', 'add → commit', 'push → add', 'init → commit → add'], 2, 'اول فایل‌ها را stage می‌کنیم و بعد commit می‌گیریم.', 'git-basics', 2),
                    SHORT('کدام دستور Git وضعیت فایل‌های تغییرکرده را نشان می‌دهد؟ (مثلاً git ...)', ['git status'], '`git status` فایل‌های modified و staged را نشان می‌دهد.', 'git-basics', 1),
                ], 'git-basics'),
                LESSON('شاخه‌ها و GitHub', 'branch، merge، push و pull', 14, 30, [
                    T('**شاخه (branch)** یک خط موازی از تاریخچه است تا روی یک قابلیت جدید کار کنی بدون اینکه کد اصلی خراب شود. **GitHub** سرویسی برای نگهداری ریپازیتوری روی اینترنت و همکاری است.'),
                    CODE('bash', <<<'CODE'
git switch -c feature/login
git add .
git commit -m "ساخت فرم ورود"
git switch main
git merge feature/login

git remote add origin https://github.com/user/repo.git
git push -u origin main
git pull
CODE, [
                        '`git switch -c` یک شاخهٔ جدید می‌سازد و به آن می‌رود.',
                        'تغییرات را روی همان شاخه commit می‌کنیم.',
                        'به `main` برمی‌گردیم و `git merge` تغییرات شاخه را با آن ادغام می‌کند.',
                        '`git remote add origin` آدرس ریپازیتوری GitHub را تعریف می‌کند.',
                        '`git push` commitها را به GitHub می‌فرستد و `git pull` تغییرات جدید را می‌گیرد.',
                    ]),
                    WARN('قبل از شروع کار روی یک پروژهٔ تیمی همیشه `git pull` بزن تا با تغییرات هم‌تیمی‌ها تداخل (conflict) پیدا نکنی.'),
                ], [
                    MCQ('دستور `git push` چه کاری می‌کند؟', ['تغییرات را از GitHub می‌گیرد', 'commitهای محلی را به ریپازیتوری راه دور می‌فرستد', 'شاخهٔ جدید می‌سازد', 'فایل‌ها را حذف می‌کند'], 2, '`push` ارسال و `pull` دریافت است.', 'git-branches', 1),
                    MCQ('چرا از شاخه (branch) استفاده می‌کنیم؟', ['برای سریع‌تر کردن کامپیوتر', 'برای کار روی قابلیت جدید بدون خراب‌کردن کد اصلی', 'برای حذف تاریخچه', 'برای رمزگذاری کد'], 2, 'شاخه‌ها کار موازی و امن را ممکن می‌کنند.', 'git-branches', 1),
                    TF('دستور git merge تغییرات یک شاخه را در شاخهٔ فعلی ادغام می‌کند.', true, 'معمولاً از `main` اجرا می‌شود و شاخهٔ ویژگی را داخلش می‌آورد.', 'git-branches', 2),
                ], 'git-branches'),
            ]),
        ],
    ],
];
