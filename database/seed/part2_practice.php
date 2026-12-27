<?php
/**
 * Part 2 seed: graded coding exercises (run in the external sandbox) and challenges.
 * Tests are stdin → stdout pairs; "hidden" tests are not shown to the learner.
 */
$T = fn(string $in, string $out, bool $hidden = false) => ['input' => $in, 'expected' => $out] + ($hidden ? ['hidden' => true] : []);

return [
    // concept slug, type, language, difficulty, question, starter, tests, hints, explanation
    'code' => [
        ['py-print', 'code', 'python', 1, "برنامه‌ای بنویس که دقیقاً عبارت `Hello, Academy!` را چاپ کند.", "# اینجا بنویس\n",
            [$T('', 'Hello, Academy!')], ['از تابع `print()` استفاده کن.', 'متن را داخل نقل‌قول بگذار: `print("...")`'], '`print()` متن را در خروجی می‌نویسد.'],
        ['py-input', 'code', 'python', 1, "یک نام از ورودی بخوان و `Hello, <name>!` چاپ کن. مثلاً برای ورودی `Ali` خروجی `Hello, Ali!` است.", "name = input()\n# ادامه را بنویس\n",
            [$T("Ali\n", 'Hello, Ali!'), $T("Sara\n", 'Hello, Sara!'), $T("Reza\n", 'Hello, Reza!', true)], ['`input()` یک رشته برمی‌گرداند.', 'برای چسباندن رشته‌ها از `+` یا f-string استفاده کن: `f"Hello, {name}!"`'], 'ورودی با `input()` خوانده و با f-string در متن قرار می‌گیرد.'],
        ['py-variables', 'code', 'python', 2, "دو عدد صحیح را (هرکدام در یک خط) بخوان و مجموعشان را چاپ کن.", "a = int(input())\nb = int(input())\n# مجموع را چاپ کن\n",
            [$T("2\n3\n", '5'), $T("-4\n10\n", '6'), $T("100\n250\n", '350', true)], ['ورودی‌ها رشته‌اند؛ با `int()` تبدیل‌شان کن (در کد اولیه انجام شده).', '`print(a + b)`'], 'بعد از تبدیل نوع، جمع روی اعداد انجام می‌شود.'],
        ['py-conditions', 'code', 'python', 2, "یک عدد صحیح بخوان. اگر زوج بود `even` و اگر فرد بود `odd` چاپ کن.", "n = int(input())\n",
            [$T("4\n", 'even'), $T("7\n", 'odd'), $T("0\n", 'even', true), $T("-3\n", 'odd', true)], ['باقی‌ماندهٔ تقسیم بر ۲ را با `%` بگیر.', '`if n % 2 == 0:` … `else:` …'], 'عدد زوج باقی‌ماندهٔ صفر بر ۲ دارد؛ در پایتون برای منفی‌ها هم همین درست است.'],
        ['py-loops', 'code', 'python', 2, "عدد `n` را بخوان و مجموع اعداد از ۱ تا n را چاپ کن.", "n = int(input())\n",
            [$T("5\n", '15'), $T("1\n", '1'), $T("100\n", '5050', true)], ['یک متغیر `total = 0` بساز.', '`for i in range(1, n + 1): total += i`'], 'حلقه `for` روی `range(1, n+1)` همهٔ اعداد را یکی‌یکی جمع می‌کند.'],
        ['py-lists', 'code', 'python', 2, "در یک خط چند عدد صحیح با فاصله داده می‌شود. بزرگ‌ترین عدد را چاپ کن.", "nums = list(map(int, input().split()))\n",
            [$T("3 9 2\n", '9'), $T("-5 -1 -8\n", '-1'), $T("7\n", '7', true)], ['می‌توانی از تابع `max()` استفاده کنی.', '`print(max(nums))`'], '`max` بزرگ‌ترین عنصر یک فهرست را برمی‌گرداند.'],
        ['py-functions', 'debug', 'python', 2, "تابع `is_adult` باید برای سن ۱۸ و بالاتر `True` برگرداند، اما یک باگ دارد. آن را درست کن (ورودی: سن؛ خروجی: True یا False).", "def is_adult(age):\n    return age > 18\n\nprint(is_adult(int(input())))\n",
            [$T("18\n", 'True'), $T("17\n", 'False'), $T("30\n", 'True', true)], ['سن دقیقاً ۱۸ هم باید بزرگسال حساب شود.', 'عملگر مقایسه را بررسی کن: `>` با `>=` فرق دارد.'], 'مرز شرط‌ها (>= در برابر >) رایج‌ترین منبع باگ است.'],
        ['py-dicts', 'code', 'python', 3, "یک خط متن بخوان و تعداد کلمه‌های **متمایز** (بدون توجه به بزرگی/کوچکی حروف) را چاپ کن.", "text = input()\n",
            [$T("a b a c\n", '3'), $T("Hello hello HELLO\n", '1'), $T("one two three\n", '3', true)], ['متن را با `.lower()` یکدست کن و با `.split()` به کلمه‌ها بشکن.', '`set` مقدارهای تکراری را حذف می‌کند: `len(set(words))`'], 'مجموعه (set) فقط عنصرهای یکتا نگه می‌دارد.'],
        ['js-variables', 'code', 'javascript', 1, "یک عدد از ورودی بخوان و دو برابرش را چاپ کن.", "const n = Number(require('fs').readFileSync(0, 'utf8').trim());\n// خروجی را با console.log چاپ کن\n",
            [$T("4\n", '8'), $T("-3\n", '-6'), $T("0\n", '0', true)], ['`console.log(n * 2)`'], '`Number(...)` رشتهٔ ورودی را به عدد تبدیل می‌کند و `console.log` چاپ می‌کند.'],
        ['js-functions', 'debug', 'javascript', 2, "تابع `square` باید مربع عدد را برگرداند اما چیزی برنمی‌گرداند (باگ). درستش کن.", "function square(x) {\n    x * x;\n}\nconst n = Number(require('fs').readFileSync(0, 'utf8').trim());\nconsole.log(square(n));\n",
            [$T("5\n", '25'), $T("-2\n", '4'), $T("0\n", '0', true)], ['تابعی که `return` ندارد `undefined` برمی‌گرداند.', 'قبل از `x * x` کلمهٔ `return` بگذار.'], 'بدون `return` مقدار محاسبه‌شده از تابع بیرون نمی‌آید.'],
        ['php-basics', 'code', 'php', 1, "یک نام از ورودی بخوان و `Hello, <name>!` چاپ کن.", "<?php\n\$name = trim(fgets(STDIN));\n// خروجی را چاپ کن\n",
            [$T("Ali\n", 'Hello, Ali!'), $T("Sara\n", 'Hello, Sara!', true)], ['در PHP برای چاپ از `echo` استفاده می‌شود.', '`echo "Hello, $name!";`'], 'در رشتهٔ با دابل‌کوتیشن، متغیرها جای‌گذاری می‌شوند.'],
        ['php-arrays', 'code', 'php', 2, "در یک خط چند عدد با فاصله داده می‌شود. مجموعشان را چاپ کن.", "<?php\n\$nums = array_map('intval', explode(' ', trim(fgets(STDIN))));\n",
            [$T("1 2 3\n", '6'), $T("10 -4\n", '6'), $T("5\n", '5', true)], ['تابع `array_sum()` مجموع آرایه را برمی‌گرداند.', '`echo array_sum($nums);`'], '`array_sum` همهٔ عنصرهای آرایه را جمع می‌کند.'],
    ],

    // slug, title, type, language, difficulty, question, answer_type, options, answer, starter, tests, hints, time_limit_sec, xp
    'challenges' => [
        ['d-len', 'طول رشته', 'daily', null, 1, 'خروجی `print(len("python") * 2)` چیست؟', 'text', null, '12', null, null, ['`len("python")` را جدا حساب کن.'], 0, 10],
        ['d-slice', 'برش رشته', 'daily', null, 1, 'خروجی `print("abcdef"[1:4])` چیست؟', 'text', null, 'bcd', null, null, ['اندیس از ۰ شروع می‌شود و انتهای برش شامل نمی‌شود.'], 0, 10],
        ['d-bool', 'منطق بولی', 'daily', null, 1, 'خروجی `print(3 > 2 and 2 > 5)` چیست؟', 'text', null, 'False', null, null, ['`and` فقط وقتی True است که هر دو طرف True باشند.'], 0, 10],
        ['d-range', 'جمع بازه', 'daily', null, 1, 'خروجی `print(sum(range(1, 5)))` چیست؟', 'text', null, '10', null, null, ['`range(1, 5)` عدد ۵ را شامل نمی‌شود.'], 120, 12],
        ['d-mod', 'باقی‌مانده', 'daily', null, 1, 'خروجی `print(17 % 5)` چیست؟', 'text', null, '2', null, null, ['`%` باقی‌ماندهٔ تقسیم را می‌دهد.'], 0, 10],
        ['w-fizz', 'FizzBuzz', 'weekly', null, 2, 'در مسئلهٔ معروف FizzBuzz (مضرب ۳ → Fizz، مضرب ۵ → Buzz، هر دو → FizzBuzz) برای عدد ۱۵ چه چاپ می‌شود؟', 'mcq', ['Fizz', 'Buzz', 'FizzBuzz', '15'], '3', null, null, ['۱۵ هم مضرب ۳ است هم ۵.'], 0, 25],
        ['w-binary', 'تبدیل باینری', 'weekly', null, 2, 'عدد باینری `1011` در مبنای ۱۰ چند است؟', 'text', null, '11', null, null, ['از راست: ۱×۱ + ۱×۲ + ۰×۴ + ۱×۸'], 300, 30],
        ['w-sql', 'ترتیب اجرای SQL', 'weekly', 'sql', 2, 'کدام عبارت ردیف‌ها را **قبل از** گروه‌بندی فیلتر می‌کند؟', 'mcq', ['HAVING', 'WHERE', 'ORDER BY', 'LIMIT'], '2', null, null, ['HAVING بعد از GROUP BY می‌آید.'], 0, 25],
        ['alg-digits', 'مجموع ارقام', 'algorithm', 'python', 2, 'یک عدد صحیح نامنفی بخوان و مجموع ارقامش را چاپ کن. مثلاً ۱۲۳ → ۶.', 'code', null, null, "n = input().strip()\n",
            [['input' => "123\n", 'expected' => '6'], ['input' => "9\n", 'expected' => '9'], ['input' => "1000\n", 'expected' => '1', 'hidden' => true], ['input' => "4057\n", 'expected' => '16', 'hidden' => true]], ['می‌توانی ورودی را همان‌طور که رشته است روی هر نویسه حلقه بزنی.', '`sum(int(ch) for ch in n)`'], 0, 30],
        ['alg-palindrome', 'متقارن؟', 'algorithm', 'python', 2, 'یک کلمه بخوان. اگر از چپ و راست یکسان خوانده می‌شود `yes` و در غیر این صورت `no` چاپ کن.', 'code', null, null, "s = input().strip()\n",
            [['input' => "racecar\n", 'expected' => 'yes'], ['input' => "hello\n", 'expected' => 'no'], ['input' => "a\n", 'expected' => 'yes', 'hidden' => true], ['input' => "abca\n", 'expected' => 'no', 'hidden' => true]], ['برعکس رشته را با `s[::-1]` بگیر.'], 0, 30],
        ['alg-primes', 'اعداد اول', 'algorithm', null, 2, 'چند عدد اول کوچک‌تر از ۲۰ وجود دارد؟', 'text', null, '8', null, null, ['۲، ۳، ۵ … را بشمار.'], 0, 20],
        ['alg-bigo', 'پیچیدگی جست‌وجوی دودویی', 'algorithm', null, 3, 'پیچیدگی زمانی جست‌وجوی دودویی (Binary Search) روی آرایهٔ مرتب‌شدهٔ n عنصری چیست؟', 'mcq', ['O(n)', 'O(log n)', 'O(n log n)', 'O(1)'], '2', null, null, ['در هر گام نصف فضا کنار گذاشته می‌شود.'], 0, 30],
        ['alg-fib', 'فیبوناچی', 'algorithm', null, 3, 'در دنبالهٔ فیبوناچی ۱، ۱، ۲، ۳، ۵، … جملهٔ دهم چند است؟', 'text', null, '55', null, null, ['۱، ۱، ۲، ۳، ۵، ۸، ۱۳، ۲۱، ۳۴، …'], 240, 30],
        ['lg-machines', 'ماشین‌ها و قطعه‌ها', 'logic', null, 3, 'اگر ۵ ماشین در ۵ دقیقه ۵ قطعه بسازند، ۱۰۰ ماشین در ۱۰۰ دقیقه چند قطعه می‌سازند؟', 'text', null, '2000', null, null, ['اول بفهم یک ماشین در هر دقیقه چه کسری از یک قطعه می‌سازد.'], 0, 30],
        ['lg-tournament', 'تورنمنت حذفی', 'logic', null, 2, 'در یک مسابقهٔ حذفی با ۱۶ تیم، در مجموع چند بازی برگزار می‌شود؟', 'text', null, '15', null, null, ['هر بازی دقیقاً یک تیم را حذف می‌کند.'], 0, 20],
        ['lg-seq', 'دنبالهٔ عددی', 'logic', null, 2, 'عدد بعدی در دنبالهٔ ۲، ۶، ۱۲، ۲۰، ۳۰ چیست؟', 'text', null, '42', null, null, ['اختلاف جمله‌ها را بنویس: ۴، ۶، ۸، ۱۰…'], 0, 20],
        ['dbg-colon', 'خطای نحوی', 'debug', 'python', 1, "کد `for i in range(3)\n    print(i)` خطا می‌دهد. مشکل چیست؟", 'mcq', ['علامت : بعد از for ندارد', 'تابع print وجود ندارد', 'range باید با حرف بزرگ باشد', 'متغیر i تعریف نشده'], '1', null, null, ['به انتهای خط اول نگاه کن.'], 0, 15],
        ['dbg-type', 'نوع خطا', 'debug', 'python', 2, 'اجرای `x = "5" + 3` در پایتون چه خطایی می‌دهد؟ (فقط نام خطا)', 'text', null, 'TypeError', null, null, ['رشته و عدد را نمی‌شود مستقیم جمع کرد.'], 0, 20],
        ['dbg-assign', 'تخصیص یا مقایسه؟', 'debug', 'python', 2, 'در `if x = 5:` چه ایرادی هست؟', 'mcq', ['به‌جای مقایسه (==) از انتساب (=) استفاده شده', 'عدد ۵ باید رشته باشد', 'if باید با حرف بزرگ باشد', 'هیچ ایرادی ندارد'], '1', null, null, ['`=` مقدار می‌دهد، `==` مقایسه می‌کند.'], 0, 15],
    ],
];
