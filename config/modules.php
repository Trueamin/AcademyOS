<?php
/**
 * Registered bot modules — order matters only for free-text handling.
 * Core, interactive learning, and commerce modules (see docs/ARCHITECTURE.md).
 */
return [
    \App\Bot\Modules\MenuModule::class,
    \App\Bot\Modules\ApiModule::class,
    \App\Bot\Modules\StartModule::class,
    \App\Bot\Modules\PlacementModule::class,
    \App\Bot\Modules\PathsModule::class,
    \App\Bot\Modules\LessonModule::class,
    \App\Bot\Modules\ProfileModule::class,
    \App\Bot\Modules\ShopModule::class,
    // Part 2
    \App\Bot\Modules\PracticeModule::class,
    \App\Bot\Modules\ReviewModule::class,
    \App\Bot\Modules\ChallengeModule::class,
    \App\Bot\Modules\GameModule::class,
    \App\Bot\Modules\ProjectModule::class,
    \App\Bot\Modules\AiModule::class,
];
