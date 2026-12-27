<?php
/**
 * Extra cron tasks (merged into cron/cron.php).  name => [minimum seconds between runs, callable returning a status string].
 * Part 2: spaced-repetition reminder.  Part 3 appends: backups, subscription expiry/reminders.
 */

use App\Bot\Modules\ReviewModule;
use App\Bot\Telegram;
use App\Core\DB;
use App\Core\Settings;

return [
    'subscription_expiry' => [300, fn(): string => \App\Services\Shop::expire()],
    'backup' => [86400, fn(): string => Settings::bool('backup_enabled',true) ? \App\Services\BackupDelivery::daily() : 'disabled'],
    'broadcast' => [60, fn(): string => \App\Services\Broadcast::run()],
    'sessions_cleanup' => [3600, function(): string {
        return 'deleted='.DB::exec('DELETE FROM admin_sessions WHERE expires_at<=NOW() OR last_seen_at<NOW()-INTERVAL 2 HOUR');
    }],
    // One friendly nudge per day at a sensible hour, only for learners who actually have something due.
    'review_reminder' => [900, function (): string {
        $from = Settings::int('reminder_hour_from', 9);
        $to = Settings::int('reminder_hour_to', 21);
        $hour = (int) date('G');
        if (!Settings::bool('review_reminders', true) || $hour < $from || $hour >= $to || (string) Settings::get('bot_token', '') === '') {
            return 'skipped (outside window or disabled)';
        }
        $tg = Telegram::fromSettings();
        $sent = $blocked = 0;
        $users = DB::all(
            "SELECT id, telegram_id, language_code FROM users WHERE onboarding_step = 'done' AND is_banned = 0 AND bot_blocked = 0
             AND (last_review_reminder IS NULL OR last_review_reminder < CURDATE()) AND last_seen_at > NOW() - INTERVAL 30 DAY
             ORDER BY id LIMIT 100"
        );
        foreach ($users as $u) {
            \App\Bot\I18n::select($u);
            $due = ReviewModule::dueCount((int) $u['id']);
            if ($due === 0) {
                continue;
            }
            $res = $tg->send((int) $u['telegram_id'], \App\Bot\I18n::get('ui540') . "\n" . fa_num($due) . \App\Bot\I18n::get('ui541'), [
                'inline_keyboard' => [[['text' => \App\Bot\I18n::get('ui542'), 'callback_data' => 'rv:go']]],
            ]);
            DB::update('users', ['last_review_reminder' => date('Y-m-d')], 'id = ?', [$u['id']]);
            if ($res['ok'] ?? false) {
                $sent++;
            } elseif (preg_match('/blocked|deactivated|chat not found/i', (string) ($res['description'] ?? ''))) {
                DB::update('users', ['bot_blocked' => 1], 'id = ?', [$u['id']]);
                $blocked++;
            }
        }
        return "sent=$sent blocked=$blocked";
    }],
];
