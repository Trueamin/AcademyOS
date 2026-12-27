<?php
declare(strict_types=1);

namespace App\Install;

use App\Core\DB;

/**
 * Idempotent schema upgrades for installs created by an earlier part.
 * New installs already get everything from schema.sql; this only adds what is missing.
 * Run:  php cli/academy.php migrate
 */
final class Migrator
{
    /** table => [column => DDL fragment] */
    private const COLUMNS = [
        'admins' => [
            'failed_attempts' => 'SMALLINT UNSIGNED NOT NULL DEFAULT 0',
            'locked_until' => 'DATETIME NULL',
            'totp_last_step' => 'BIGINT NULL',
        ],
        'transactions' => ['order_key' => 'CHAR(32) NULL'],
        'users' => [
            'referral_code' => 'VARCHAR(12) NULL',
            'referred_by' => 'BIGINT UNSIGNED NULL',
            'last_review_reminder' => 'DATE NULL',
        ],
    ];

    /** @return string[] human-readable list of changes */
    public static function run(): array
    {
        $done = [];
        Installer::importSchema(DB::pdo()); // CREATE IF NOT EXISTS only: new tables on upgrade
        foreach (self::COLUMNS as $table => $cols) {
            foreach ($cols as $col => $ddl) {
                $has = DB::val('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $col]);
                if (!$has) {
                    DB::pdo()->exec("ALTER TABLE `$table` ADD COLUMN `$col` $ddl");
                    $done[] = "$table.$col added";
                }
            }
        }
        $idx = DB::val("SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'uq_referral'");
        if (!$idx) {
            DB::pdo()->exec('ALTER TABLE users ADD UNIQUE KEY uq_referral (referral_code)');
            $done[] = 'users.uq_referral added';
        }
        foreach (['uq_order_key'=>'order_key','uq_authority'=>'authority'] as $name=>$col) {
            if (!DB::val("SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='transactions' AND INDEX_NAME=?",[$name])) {
                DB::pdo()->exec("ALTER TABLE transactions ADD UNIQUE KEY $name ($col)");
                $done[] = "transactions.$name added";
            }
        }
        // Do not infer historic retention: observation begins at migration.
        if (!\App\Core\Settings::get('activity_since')) {
            \App\Core\Settings::set('activity_since', date('Y-m-d'));
        }
        return $done;
    }
}
