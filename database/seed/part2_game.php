<?php
/** Part 2 seed: achievements + missions (metrics are evaluated from real DB data by App\Services\Events). */
return [
    // code, title, description, icon, metric, threshold, xp_reward, sort
    'achievements' => [
        ['first-lesson', 'اولین قدم', 'اولین درس را تمام کن', '👣', 'lessons_completed', 1, 10, 10],
        ['lessons-5', 'دانش‌آموز مشتاق', '۵ درس تمام کن', '📗', 'lessons_completed', 5, 25, 11],
        ['lessons-15', 'کتاب‌خوان', '۱۵ درس تمام کن', '📚', 'lessons_completed', 15, 60, 12],
        ['lessons-40', 'دانشجوی همیشگی', '۴۰ درس تمام کن', '🎓', 'lessons_completed', 40, 150, 13],
        ['ex-10', 'تمرین‌کار', '۱۰ تمرین را درست حل کن', '✍️', 'exercises_correct', 10, 20, 20],
        ['ex-50', 'دقیق و پیگیر', '۵۰ تمرین را درست حل کن', '🎯', 'exercises_correct', 50, 70, 21],
        ['ex-150', 'ماشین تمرین', '۱۵۰ تمرین را درست حل کن', '⚙️', 'exercises_correct', 150, 200, 22],
        ['code-1', 'اولین کد اجراشده', 'اولین تمرین کدنویسی را قبول کن', '💻', 'code_passed', 1, 30, 30],
        ['code-10', 'کدنویس واقعی', '۱۰ تمرین کدنویسی را قبول کن', '🧑‍💻', 'code_passed', 10, 120, 31],
        ['streak-3', 'سه‌روزه', '۳ روز پیاپی یاد بگیر', '🔥', 'streak', 3, 15, 40],
        ['streak-7', 'هفتهٔ آتشین', '۷ روز پیاپی یاد بگیر', '🔥', 'streak', 7, 50, 41],
        ['streak-30', 'عادت فولادین', '۳۰ روز پیاپی یاد بگیر', '🏔', 'streak', 30, 300, 42],
        ['xp-100', 'صد امتیازی', 'به ۱۰۰ XP برس', '⭐', 'xp', 100, 0, 50],
        ['xp-500', 'پانصد امتیازی', 'به ۵۰۰ XP برس', '🌟', 'xp', 500, 0, 51],
        ['xp-2000', 'ستارهٔ آکادمی', 'به ۲۰۰۰ XP برس', '💫', 'xp', 2000, 0, 52],
        ['chal-1', 'چالش‌پذیر', 'اولین چالش را حل کن', '🧩', 'challenges_solved', 1, 15, 60],
        ['chal-10', 'حل‌کنندهٔ مسئله', '۱۰ چالش را حل کن', '🏆', 'challenges_solved', 10, 100, 61],
        ['chal-30', 'استاد چالش', '۳۰ چالش را حل کن', '👑', 'challenges_solved', 30, 300, 62],
        ['project-1', 'سازنده', 'اولین پروژه‌ات تأیید شود', '🛠', 'projects_completed', 1, 50, 70],
        ['project-3', 'نمونه‌کارساز', 'سه پروژه‌ات تأیید شود', '🎒', 'projects_completed', 3, 200, 71],
        ['path-1', 'فارغ‌التحصیل مسیر', 'یک مسیر یادگیری را کامل کن', '🏁', 'paths_completed', 1, 150, 80],
        ['ai-5', 'کنجکاو', '۵ بار از مربی هوشمند کمک بگیر', '🤖', 'ai_questions', 5, 10, 90],
    ],
    // code, title, type, metric, target, xp_reward
    'missions' => [
        ['d-lesson', 'یک درس تمام کن', 'daily', 'lessons_completed', 1, 15],
        ['d-exercises', '۵ تمرین را درست حل کن', 'daily', 'exercises_correct', 5, 10],
        ['d-review', '۳ سؤال مرور را پاسخ بده', 'daily', 'reviews_done', 3, 10],
        ['d-challenge', 'یک چالش را حل کن', 'daily', 'challenges_solved', 1, 15],
        ['d-code', 'یک تمرین کدنویسی را قبول کن', 'daily', 'code_passed', 1, 15],
        ['w-lessons', 'این هفته ۵ درس تمام کن', 'weekly', 'lessons_completed', 5, 60],
        ['w-exercises', 'این هفته ۲۵ تمرین درست حل کن', 'weekly', 'exercises_correct', 25, 60],
        ['w-challenges', 'این هفته ۳ چالش حل کن', 'weekly', 'challenges_solved', 3, 60],
        ['w-review', 'این هفته ۱۵ سؤال مرور پاسخ بده', 'weekly', 'reviews_done', 15, 50],
    ],
];
