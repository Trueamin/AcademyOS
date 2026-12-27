<?php
require_once __DIR__ . '/_helpers.php';

return [
    [
        'path'=>'react',
        'concepts'=>[
            'react-component-props'=>['کامپوننت و props','JSX، تابع کامپوننت و ورودی فقط‌خواندنی'],
            'react-state-list'=>['state و لیست‌ها','useState، رخداد و کلید پایدار'],
        ],
        'chapters'=>[
            CHAPTER('کامپوننت و JSX','ساخت UI از توابع','intermediate',1,[
                LESSON('کارت محصول با کامپوننت','JSX و ارسال props',15,25,[
                    T('React رابط کاربری را از کامپوننت‌های قابل استفادهٔ مجدد تشکیل می‌دهد. کامپوننت تابعی است که JSX برمی‌گرداند. JSX شبیه HTML است ولی مقادیر JavaScript را داخل آکولاد قرار می‌دهد. در یک پروژهٔ React، کد زیر را در App.jsx بگذار.'),
                    CODE('jsx',<<<'CODE'
function ProductCard({ name, price }) {
  return (
    <article>
      <h2>{name}</h2>
      <p>{price.toLocaleString("fa-IR")} تومان</p>
    </article>
  );
}

export default function App() {
  return <ProductCard name="دفتر" price={25000} />;
}
CODE,[
                        '`ProductCard` با حرف بزرگ شروع می‌شود تا React آن را کامپوننت بداند.',
                        '`{ name, price }` دو prop را از آبجکت ورودی استخراج می‌کند.',
                        'آکولاد در JSX مقدار JavaScript را نمایش می‌دهد؛ قیمت عدد است چون با آکولاد ارسال شده.',
                        '`App` کامپوننت والد است؛ داده را به کارت فرزند می‌دهد.',
                    ]),
                    TIP('برای تمرین، یک ProductCard دیگر با نام «مداد» و قیمت ۵۰۰۰ داخل یک div در App اضافه کن.'),
                    WARN('props را داخل فرزند تغییر نده؛ والد صاحب داده است.'),
                ],[
                    MCQ('برای ارسال عدد ۱۲ به prop price چه می‌نویسیم؟',['price="12"','price={12}','price=12','{price:12}'],2,'آکولاد باعث ارسال مقدار عددی می‌شود.','react-component-props',2),
                    TF('نام کامپوننت سفارشی در JSX بهتر است با حرف بزرگ شروع شود.',true,'React نام‌های کوچک را تگ‌های داخلی می‌داند.','react-component-props',1),
                    SHORT('در JSX به‌جای ویژگی class از چه نامی استفاده می‌شود؟','className','ویژگی className کلاس CSS عنصر را تعیین می‌کند.','react-component-props',2),
                ],'react-component-props'),
            ]),
            CHAPTER('تعامل و داده','رخداد و state','intermediate',2,[
                LESSON('سبد خرید با state','به‌روزرسانی امن شمارنده و لیست',18,30,[
                    T('state داده‌ای است که بین رندرها باقی می‌ماند. تغییر state با setter باعث رندر دوباره می‌شود. وقتی مقدار بعدی به قبلی وابسته است، فرم تابعی setter را استفاده کن.'),
                    CODE('jsx',<<<'CODE'
import { useState } from "react";

const items = [
  { id: 1, title: "کتاب" },
  { id: 2, title: "دفتر" }
];

export default function App() {
  const [cart, setCart] = useState([]);
  function add(item) {
    setCart(prev => [...prev, item.id]);
  }
  return (
    <section>
      <p>تعداد: {cart.length}</p>
      {items.map(item => (
        <button key={item.id} onClick={() => add(item)}>
          {item.title}
        </button>
      ))}
    </section>
  );
}
CODE,[
                        '`useState([])` سبد خالی و setter را ایجاد می‌کند.',
                        '`prev => [...prev, item.id]` آرایهٔ تازه می‌سازد و state قبلی را تغییر نمی‌دهد.',
                        '`map` از هر محصول یک دکمه می‌سازد؛ key باید شناسهٔ پایدار باشد.',
                        'تابع onClick هنگام کلیک اجرا می‌شود، نه هنگام رندر.',
                    ]),
                    TIP('تمرین عملی: دکمهٔ پاک‌کردن سبد را با onClick و setCart([]) اضافه کن؛ سپس سه محصول انتخاب کن.'),
                ],[
                    MCQ('بعد از کلیک روی سه دکمه، cart.length چند است؟',['۰','۱','۲','۳'],4,'هر کلیک یک id به آرایه اضافه می‌کند.','react-state-list',2),
                    TF('تغییر مستقیم cart با push جایگزین مناسبی برای setCart است.',false,'state نباید مستقیم تغییر کند؛ setter لازم است.','react-state-list',2),
                    MCQ('برای key یک لیست قابل مرتب‌سازی بهترین گزینه چیست؟',['index','Math.random()','id یکتای داده','عنوان ثابت'],3,'id در رندرهای مختلف پایدار است.','react-state-list',3),
                ],'react-state-list'),
            ]),
        ],
    ],
    [
        'path'=>'nodejs','concepts'=>[
            'node-modules-files'=>['ماژول و فایل در Node.js','ES module و fs/promises'],
            'node-http-json'=>['سرور HTTP و JSON','مسیر، وضعیت پاسخ و Content-Type'],
        ],
        'chapters'=>[
            CHAPTER('جاوااسکریپت خارج از مرورگر','ماژول‌ها و فایل','intermediate',1,[
                LESSON('خواندن فایل با Promise','ساخت ابزار خط فرمان بدون بلاک کردن',16,25,[
                    T('Node.js محیط اجرای JavaScript خارج از مرورگر است. ماژول fs/promises عملیات فایل را با Promise ارائه می‌کند. فایل data.txt را در پوشهٔ تمرین بساز و در آن چند خط بنویس. سپس کد را با نام count.mjs ذخیره و با node count.mjs اجرا کن.'),
                    CODE('javascript',<<<'CODE'
import { readFile } from "node:fs/promises";

try {
  const text = await readFile(
    new URL("./data.txt", import.meta.url), "utf8"
  );
  const lines = text.split(/\r?\n/).filter(s => s.trim() !== "");
  console.log(lines.length);
} catch (err) {
  console.error("Could not read the file:", err.message);
  process.exitCode = 1;
}
CODE,[
                        'import تابع آمادهٔ خواندن فایل را از ماژول داخلی می‌آورد.',
                        'آدرس نسبی با import.meta.url نسبت به فایل برنامه حل می‌شود.',
                        'utf8 خروجی را به رشته تبدیل می‌کند؛ split و filter خط‌های غیرخالی را می‌شمارند.',
                        'catch خطای نبودن فایل یا دسترسی را نشان می‌دهد و کد خروج را ۱ می‌کند.',
                    ]),
                    TIP('تمرین عملی: داده را به «یک\nدو\n\nسه» تغییر بده؛ خروجی باید 3 باشد. نام فایل را عوض کن و خطا را بررسی کن.'),
                ],[
                    MCQ('readFile با encoding برابر utf8 چه نوع مقداری در Promise برمی‌گرداند؟',['عدد','رشته','boolean','آرایه'],2,'utf8 محتوا را به رشته تبدیل می‌کند.','node-modules-files',2),
                    TF('await در فایل .mjs می‌تواند در سطح بالای ماژول استفاده شود.',true,'ES module از top-level await پشتیبانی می‌کند.','node-modules-files',2),
                    SHORT('در مثال، برای اعلام شکست به سیستم عامل کدام property تنظیم شده است؟','process.exitCode','exitCode غیرصفر نشانهٔ شکست است.','node-modules-files',3),
                ],'node-modules-files'),
            ]),
            CHAPTER('ساخت API ساده','HTTP بدون فریم‌ورک','intermediate',2,[
                LESSON('API وضعیت و مسیر ۴۰۴','سرور داخلی Node.js',18,30,[
                    T('یک API HTTP برای درخواست مرورگر پاسخ می‌فرستد. متد، مسیر و کد وضعیت معنی درخواست و پاسخ را تعیین می‌کنند. این مثال روی localhost اجرا می‌شود؛ آن را به‌شکل server.mjs ذخیره کن و با node server.mjs اجرا کن.'),
                    CODE('javascript',<<<'CODE'
import { createServer } from "node:http";
const server = createServer((req, res) => {
  res.setHeader("Content-Type", "application/json; charset=utf-8");
  if (req.method === "GET" && req.url === "/health") {
    res.statusCode = 200;
    res.end(JSON.stringify({ ok: true }));
  } else {
    res.statusCode = 404;
    res.end(JSON.stringify({ error: "Not found" }));
  }
});
server.listen(3000, "127.0.0.1");
CODE,[
                        'createServer تابعی را برای هر درخواست اجرا می‌کند.',
                        'Content-Type به کلاینت می‌گوید پاسخ JSON است.',
                        'GET /health موفقیت 200 و یک آبجکت JSON می‌دهد.',
                        'res.end پاسخ را پایان می‌دهد؛ listen فقط روی loopback منتظر می‌ماند.',
                    ]),
                    TIP('در ترمینال دیگری curl -i http://127.0.0.1:3000/health و سپس /missing را اجرا کن. کدهای 200 و 404 را مقایسه کن.'),
                    WARN('این سرور آموزشی است؛ برای انتشار واقعی باید ورودی، HTTPS، احراز هویت و محدودیت نرخ داشته باشد.'),
                ],[
                    MCQ('GET /missing چه کد وضعیتی دارد؟',['200','201','404','500'],3,'مسیر ناشناخته وارد شاخهٔ else می‌شود.','node-http-json',2),
                    SHORT('برای ساخت رشتهٔ JSON از آبجکت JavaScript چه تابعی استفاده شده؟','JSON.stringify','JSON.stringify مقدار را سریالیزه می‌کند.','node-http-json',2),
                    TF('res.end باید در هر شاخهٔ پاسخ صدا زده شود.',true,'پاسخ بدون پایان‌یافتن ممکن است معطل بماند.','node-http-json',2),
                ],'node-http-json'),
            ]),
        ],
    ],
    [
        'path'=>'linux','concepts'=>[
            'linux-files-shell'=>['مسیرها و فایل‌ها','pwd، ls، mkdir، cd و مسیر نسبی'],
            'linux-permissions-pipes'=>['مجوزها و خط لوله','chmod، grep و wc'],
        ],
        'chapters'=>[
            CHAPTER('ترمینال و مسیرها','تمرین در پوشهٔ شخصی','beginner',1,[
                LESSON('ساخت فضای کاری','مسیر مطلق و نسبی',12,20,[
                    T('در ترمینال، هر دستور نسبت به دایرکتوری کاری فعلی اجرا می‌شود. pwd آن مسیر را چاپ می‌کند و cd آن را تغییر می‌دهد. فقط در پوشهٔ تمرینی خودت کار کن.'),
                    CODE('bash',<<<'CODE'
mkdir -p "$HOME/academy-lab/notes"
cd "$HOME/academy-lab"
pwd
printf '%s\n' 'Hello Linux' > notes/intro.txt
ls -l notes
cat notes/intro.txt
CODE,[
                        'mkdir -p پوشه و والدهای لازم را می‌سازد؛ اگر وجود دارد خطا نمی‌دهد.',
                        'متغیر HOME به پوشهٔ خانگی اشاره می‌کند؛ کوتیشن از فاصله در مسیر محافظت می‌کند.',
                        'علامت > خروجی printf را در فایل می‌نویسد و محتوای قبلی را جایگزین می‌کند.',
                        'ls -l مشخصات فایل را نشان می‌دهد و cat محتوا را چاپ می‌کند.',
                    ]),
                    WARN('علامت > فایل موجود را بازنویسی می‌کند. پیش از اجرا مسیر را بررسی کن؛ از دستورات حذف روی فایل‌های واقعی استفاده نکن.'),
                    TIP('تمرین: با cd notes وارد پوشه شو، pwd را بررسی کن، با cd .. به پوشهٔ والد برگرد.'),
                ],[
                    MCQ('کدام دستور مسیر کاری فعلی را چاپ می‌کند؟',['ls','cd','pwd','cat'],3,'pwd یعنی print working directory.','linux-files-shell',1),
                    SHORT('برای رفتن به پوشهٔ والد چه دستور کوتاهی می‌نویسیم؟','cd ..','دو نقطه نماد والد است.','linux-files-shell',1),
                    TF('عملگر > محتوا را به انتهای فایل موجود اضافه می‌کند.',false,'برای افزودن به انتها از >> استفاده می‌شود.','linux-files-shell',2),
                ],'linux-files-shell'),
            ]),
            CHAPTER('فیلتر و دسترسی','خط لوله و حفاظت فایل','beginner',2,[
                LESSON('شمارش خطاها و مجوز خواندن','grep، pipe و chmod',15,25,[
                    T('خط لولهٔ (|) خروجی استاندارد یک فرمان را به ورودی فرمان بعدی می‌فرستد. مجوزهای فایل برای مالک، گروه و دیگران تعیین می‌کنند چه کسی بتواند بخواند، بنویسد یا اجرا کند.'),
                    CODE('bash',<<<'CODE'
cd "$HOME/academy-lab"
printf '%s\n' 'INFO start' 'ERROR missing' 'ERROR timeout' > app.log
grep '^ERROR' app.log | wc -l
chmod 600 app.log
ls -l app.log
CODE,[
                        'printf سه خط دادهٔ تمرینی تولید می‌کند.',
                        'grep فقط خط‌هایی را انتخاب می‌کند که با ERROR شروع شوند.',
                        'wc -l تعداد خط‌ها را می‌شمارد؛ اینجا 2 است.',
                        'chmod 600 یعنی مالک read/write دارد و گروه و دیگران هیچ مجوزی ندارند.',
                    ]),
                    TIP('تمرین: با grep INFO تعداد پیام‌های INFO را بشمار. سپس خروجی ls -l را بخوان: rw-------.'),
                ],[
                    SHORT('خروجی grep در مثال چند خط به wc می‌فرستد؟',['2','۲'],'دو خط با ERROR آغاز می‌شوند.','linux-permissions-pipes',1),
                    MCQ('chmod 600 چه دسترسی می‌دهد؟',['همه اجرا','مالک خواندن و نوشتن','گروه نوشتن','همه خواندن'],2,'عدد 6 = 4+2، read + write مالک.','linux-permissions-pipes',2),
                    TF('pipe خروجی استاندارد سمت چپ را به ورودی سمت راست وصل می‌کند.',true,'این ترکیب امکان ساخت ابزارهای کوچک زنجیره‌ای را می‌دهد.','linux-permissions-pipes',1),
                ],'linux-permissions-pipes'),
            ]),
        ],
    ],
    [
        'path'=>'c-cpp','concepts'=>[
            'c-array-loop'=>['آرایه و حلقه در C','اندیس صفر، اندازه و کنترل حدود'],
            'cpp-vector-raii'=>['vector و مدیریت منابع C++','STL، RAII و حلقهٔ range-based'],
        ],
        'chapters'=>[
            CHAPTER('مبانی C','کامپایل و آرایهٔ عددی','beginner',1,[
                LESSON('میانگین اعداد در C','آرایه و حلقهٔ for',18,25,[
                    T('C یک زبان کامپایل‌شونده است. برنامه با main شروع می‌شود. در آرایه، اولین اندیس صفر است و آخرین اندیس اندازه منهای یک. با gcc -Wall -Wextra mean.c -o mean و سپس ./mean برنامه را اجرا کن.'),
                    CODE('c',<<<'CODE'
#include <stdio.h>
int main(void) {
    int scores[] = {12, 16, 20};
    size_t n = sizeof scores / sizeof scores[0];
    int sum = 0;
    for (size_t i = 0; i < n; ++i) {
        sum += scores[i];
    }
    printf("%.2f\n", (double)sum / n);
    return 0;
}
CODE,[
                        'stdio.h اعلان printf را فراهم می‌کند.',
                        'sizeof کل آرایه تقسیم بر sizeof یک عنصر تعداد عنصرهای همان آرایه را می‌دهد.',
                        'شرط i < n جلوی خواندن بیرون آرایه را می‌گیرد.',
                        'تبدیل sum به double باعث تقسیم اعشاری می‌شود؛ خروجی 16.00 است.',
                    ]),
                    WARN('در C خواندن یا نوشتن بیرون از آرایه رفتار تعریف‌نشده دارد؛ اندازه را همیشه بررسی کن. sizeof روی پارامتر آرایه که به pointer تبدیل شده، تعداد عناصر را نمی‌دهد.'),
                    TIP('تمرین: اعداد را به 10، 15 و 20 تغییر بده؛ خروجی باید 15.00 باشد.'),
                ],[
                    SHORT('آخرین اندیس آرایه‌ای با ۳ عنصر چیست؟',['2','۲'],'اندیس‌ها ۰،۱،۲ هستند.','c-array-loop',1),
                    MCQ('چرا (double)sum استفاده شده است؟',['تغییر آرایه','تقسیم اعشاری','خروجی رشته','حذف حلقه'],2,'در صورت عدد صحیح بودن هر دو عملوند، تقسیم صحیح می‌شود.','c-array-loop',2),
                    TF('دسترسی به scores[3] در مثال ایمن است.',false,'اندیس ۳ بیرون از آرایه است.','c-array-loop',1),
                ],'c-array-loop'),
            ]),
            CHAPTER('C++ مدرن','ظرف‌های استاندارد و توابع','beginner',2,[
                LESSON('لیست پویا با std::vector','افزودن و جمع‌زدن امن',18,25,[
                    T('C++ علاوه بر سبک C، ابزارهای سطح بالاتری برای مدیریت داده دارد. vector اندازهٔ پویا دارد و حافظهٔ خودش را هنگام از بین رفتن شیء آزاد می‌کند (RAII). این برنامه را با g++ -std=c++17 -Wall -Wextra scores.cpp -o scores اجرا کن.'),
                    CODE('cpp',<<<'CODE'
#include <iostream>
#include <vector>

int main() {
    std::vector<int> scores{10, 15};
    scores.push_back(20);

    int sum = 0;
    for (int score : scores) {
        sum += score;
    }
    std::cout << scores.size() << " scores, sum=" << sum << '\n';
}
CODE,[
                        'vector<int> ظرفی برای عددهای صحیح است.',
                        'push_back عنصر جدید را به انتها اضافه می‌کند.',
                        'حلقهٔ range-based تک‌تک مقدارهای scores را می‌خواند.',
                        'size تعداد عناصر را می‌گوید؛ sum برابر 45 است و حافظه خودکار آزاد می‌شود.',
                    ]),
                    TIP('تمرین: مقدار 25 را هم با push_back اضافه کن. خروجی باید 4 scores, sum=70 باشد.'),
                    WARN('پس از push_back ممکن است حافظهٔ vector جابه‌جا شود؛ اشاره‌گرها و iteratorهای قبلی را بدون بررسی نگه ندار. برای دسترسی با بررسی حدود از at استفاده کن.'),
                ],[
                    MCQ('در مثال پس از push_back اندازهٔ vector چند است؟',['۱','۲','۳','۴'],3,'ابتدا دو عنصر داریم و یک عنصر اضافه شده است.','cpp-vector-raii',1),
                    SHORT('جمع اعداد مثال قبل از تمرین اضافی؟',['45','۴۵'],'10+15+20=45.','cpp-vector-raii',1),
                    TF('std::vector هنگام پایان عمر شیء حافظهٔ خودش را آزاد می‌کند.',true,'مدیریت منابع خودکار از اصول RAII است.','cpp-vector-raii',2),
                ],'cpp-vector-raii'),
            ]),
        ],
    ],
];
