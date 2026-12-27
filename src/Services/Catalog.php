<?php
declare(strict_types=1);

namespace App\Services;

/** Static option lists used by onboarding & profile. */
final class Catalog
{
    public const GOALS = [
        'job' => '💼 ورود به بازار کار',
        'project' => '🛠 ساخت پروژه و استارتاپ',
        'uni' => '🎓 درس و دانشگاه',
        'hobby' => '🎮 علاقه و سرگرمی',
        'security' => '🛡 امنیت و هک اخلاقی',
        'ai' => '🤖 هوش مصنوعی و داده',
    ];

    /** interest key => [label, path slugs] */
    public const INTERESTS = [
        'python' => ['🐍 Python', ['python']],
        'web' => ['🌐 وب (HTML/CSS/JS)', ['html-css', 'javascript', 'react', 'frontend']],
        'backend' => ['⚙️ بک‌اند (PHP/Node/SQL)', ['php', 'nodejs', 'sql', 'backend']],
        'systems' => ['🧱 C / C++ / Java', ['c-cpp', 'java']],
        'security' => ['🛡 امنیت و لینوکس', ['cybersecurity', 'linux']],
        'ai' => ['🤖 AI و Machine Learning', ['machine-learning', 'artificial-intelligence']],
        'tools' => ['🧰 Git و ابزارها', ['git-github']],
    ];

    public const TIMES = [15 => '۱۵ دقیقه', 30 => '۳۰ دقیقه', 60 => '۱ ساعت', 120 => '۲ ساعت یا بیشتر'];

    public const SELF_LEVELS = [
        'none' => '🌱 هیچ تجربه‌ای ندارم',
        'some' => '🌿 کمی بلدم (متغیر، شرط، حلقه)',
        'experienced' => '🌳 قبلاً پروژه نوشته‌ام',
    ];

    public const LEVEL_RANK = ['beginner' => 1, 'intermediate' => 2, 'advanced' => 3];

    public static function selfToLevel(?string $self): string
    {
        return match ($self) {
            'some' => 'intermediate',
            'experienced' => 'advanced',
            default => 'beginner',
        };
    }
}
