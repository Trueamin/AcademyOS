<?php
/**
 * The 17 learning paths requested in the spec.  A path is visible to learners only when it is
 * "published" AND has at least one published lesson, so paths without content stay hidden until
 * you write their lessons in the admin panel (Content → Lessons) and publish them.
 */
return [
    ['python', 'Python', 'از صفر تا ساخت ابزار و اسکریپت', "زبانی ساده و قدرتمند برای اتوماسیون، وب، تحلیل داده و هوش مصنوعی. در این مسیر از متغیر و شرط شروع می‌کنی و تا توابع و ساختارهای داده می‌روی.", '🐍', 'language', 'beginner', 10, 'published'],
    ['php', 'PHP', 'زبان قدرتمند وب‌سایت‌ها و API', "پایه‌های PHP مدرن: متغیرها، آرایه‌ها، حلقه‌ها و مفاهیمی که برای ساخت سایت و ربات تلگرام لازم داری.", '🐘', 'language', 'beginner', 20, 'published'],
    ['javascript', 'JavaScript', 'زبان زندهٔ مرورگر و وب', "از متغیرها و توابع تا منطق برنامه؛ پایهٔ همهٔ مسیرهای فرانت‌اند و Node.js.", '🟨', 'language', 'beginner', 30, 'published'],
    ['html-css', 'HTML و CSS', 'ساخت و استایل صفحات وب', "اسکلت صفحه را با HTML بساز و با CSS ظاهرش را طراحی کن. اولین قدم برای هر توسعه‌دهندهٔ وب.", '🎨', 'web', 'beginner', 40, 'published'],
    ['react', 'React', 'ساخت رابط‌های کاربری مدرن', "کتابخانهٔ محبوب برای ساخت UIهای کامپوننتی. (پیش‌نیاز: JavaScript)", '⚛️', 'web', 'intermediate', 50, 'published'],
    ['nodejs', 'Node.js', 'جاوااسکریپت در سمت سرور', "ساخت سرور، API و ابزارهای خط فرمان با Node.js. (پیش‌نیاز: JavaScript)", '🟢', 'web', 'intermediate', 60, 'published'],
    ['c-cpp', 'C و C++', 'فهم عمیق حافظه و سیستم', "زبان‌هایی که پایهٔ سیستم‌عامل‌ها، بازی‌ها و نرم‌افزارهای پرسرعت‌اند.", '⚙️', 'language', 'beginner', 70, 'published'],
    ['java', 'Java', 'شیءگرایی و برنامه‌های بزرگ', "زبان استاندارد دنیای سازمانی و اندروید با تمرکز بر OOP.", '☕', 'language', 'beginner', 80, 'draft'],
    ['sql', 'SQL و پایگاه داده', 'ذخیره و پرس‌وجوی داده', "یاد بگیر داده‌ها را در جدول‌ها ذخیره کنی و با SQL از آن‌ها سؤال بپرسی.", '🗄', 'data', 'beginner', 90, 'published'],
    ['git-github', 'Git و GitHub', 'مدیریت نسخه و کار تیمی', "ابزار روزمرهٔ هر برنامه‌نویس: ذخیرهٔ تاریخچهٔ کد، شاخه‌ها و همکاری روی GitHub.", '🔀', 'tools', 'beginner', 100, 'published'],
    ['linux', 'Linux', 'کار با ترمینال و سرور', "دستورات ضروری لینوکس، فایل‌سیستم، دسترسی‌ها و کار با سرور.", '🐧', 'tools', 'beginner', 110, 'published'],
    ['cybersecurity', 'Cybersecurity', 'امنیت و هک اخلاقی', "مبانی امنیت، حملات رایج وب و راه‌های دفاع. (پیش‌نیاز: وب و Linux)", '🛡', 'security', 'intermediate', 120, 'draft'],
    ['machine-learning', 'Machine Learning', 'یادگیری ماشین عملی', "از رگرسیون و طبقه‌بندی تا ارزیابی مدل. (پیش‌نیاز: Python)", '🤖', 'data', 'intermediate', 130, 'draft'],
    ['artificial-intelligence', 'Artificial Intelligence', 'هوش مصنوعی و مدل‌های زبانی', "مفاهیم AI، شبکه‌های عصبی و کار با APIهای هوش مصنوعی.", '🧠', 'data', 'intermediate', 140, 'draft'],
    ['backend', 'Backend Development', 'مسیر کامل توسعهٔ بک‌اند', "مسیر ترکیبی: زبان، دیتابیس، API، احراز هویت و استقرار.", '🏗', 'track', 'intermediate', 150, 'draft'],
    ['frontend', 'Frontend Development', 'مسیر کامل توسعهٔ فرانت‌اند', "مسیر ترکیبی: HTML/CSS، JavaScript، React و بهینه‌سازی.", '🖼', 'track', 'beginner', 160, 'draft'],
    ['full-stack', 'Full Stack Development', 'از رابط کاربری تا سرور', "مسیر جامع برای ساخت یک محصول کامل از صفر.", '🚀', 'track', 'intermediate', 170, 'draft'],
];
