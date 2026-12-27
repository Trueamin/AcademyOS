<?php
declare(strict_types=1);

/**
 * Academy CLI.   php cli/academy.php <command> [args]
 *
 *   setup                   one-command full setup from config/config.php
 *   install                 full setup if setup section exists, otherwise legacy schema install
 *   migrate                 add columns introduced by later parts to an existing install
 *   seed                    (re)run the idempotent content seeder
 *   admin:create <u> <p>    create / reset an owner account
 *   webhook:set             register the webhook + bot commands with Telegram
 *   webhook:info            show Telegram's webhook status
 *   webhook:delete          remove the webhook
 *   cron                    run scheduled tasks now
 */

if (PHP_SAPI !== 'cli') {
    exit('CLI only');
}
require dirname(__DIR__) . '/src/bootstrap.php';

use App\Bot\Kernel;
use App\Bot\Telegram;
use App\Core\Config;
use App\Core\DB;
use App\Core\Settings;

$cmd = $argv[1] ?? 'help';
$out = static fn(string $s) => print($s . PHP_EOL);

switch ($cmd) {
    case 'setup':
        exit(\App\Install\ConfigInstaller::run());

    case 'install':
        if (is_array(Config::get('setup'))) exit(\App\Install\ConfigInstaller::run());
        $pdo = \App\Install\Installer::pdo((array) Config::get('db'), true);
        $out('schema statements: ' . \App\Install\Installer::importSchema($pdo));
        DB::setPdo($pdo);
        $out('seed: ' . json_encode(\App\Seed\Seeder::run()));
        Settings::set('activity_since', (string)Settings::get('activity_since',date('Y-m-d')));
        \App\Install\Installer::lock();
        $out('done. Now: admin:create <user> <pass>  and  webhook:set');
        break;

    case 'migrate':
        $out(json_encode(\App\Install\Migrator::run()) . ' (schema upgrades applied)');
        break;

    case 'backup':
        $out(\App\Services\Backup::create());
        break;

    case 'restore':
        if (empty($argv[2]) || ($argv[3] ?? '') !== '--yes') {
            $out('usage: restore file.zip --yes (replaces database rows; stop webhook/cron first)');
            exit(1);
        }
        \App\Services\Backup::restore($argv[2]);
        $out('restored; admin sessions revoked');
        break;

    case 'user:ban':
        if (!ctype_digit($argv[2]??'') || !DB::update('users',['is_banned'=>1,'ban_reason'=>mb_substr($argv[3]??'CLI',0,255)],'id=?',[(int)$argv[2]])) exit(1);
        $out('user banned');
        break;

    case 'stats':
        $out(json_encode(\App\Services\Reports::data(),JSON_UNESCAPED_UNICODE));
        break;

    case 'seed':
        $out(json_encode(\App\Seed\Seeder::run(), JSON_UNESCAPED_UNICODE));
        break;

    case 'admin:create':
        [$u, $p] = [$argv[2] ?? '', $argv[3] ?? ''];
        if (!preg_match('/^[a-zA-Z0-9_.-]{3,40}$/', $u) || strlen($p) < 8) {
            $out('usage: admin:create <username 3-40 chars> <password ≥ 8 chars>');
            exit(1);
        }
        DB::upsert('admins', ['username' => $u, 'password_hash' => password_hash($p, PASSWORD_DEFAULT), 'display_name' => $u, 'role' => 'owner', 'is_active' => 1], ['password_hash', 'role', 'is_active']);
        $out("owner '$u' ready");
        break;

    case 'webhook:set':
        $url = base_url('webhook.php');
        $secret = (string) Settings::get('webhook_secret', '');
        if ($secret === '') {
            $secret = bin2hex(random_bytes(24));
            Settings::set('webhook_secret', $secret, true);
        }
        $tg = Telegram::fromSettings();
        $out('setWebhook ' . $url . ' → ' . json_encode($tg->setWebhook($url, $secret), JSON_UNESCAPED_UNICODE));
        new Kernel($tg);
        $out('setMyCommands → ' . json_encode($tg->setCommands(Kernel::allCommands()), JSON_UNESCAPED_UNICODE));
        break;

    case 'webhook:info':
        $out(json_encode(Telegram::fromSettings()->call('getWebhookInfo'), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        break;

    case 'webhook:delete':
        $out(json_encode(Telegram::fromSettings()->call('deleteWebhook'), JSON_UNESCAPED_UNICODE));
        break;

    case 'cron':
        require APP_ROOT . '/cron/cron.php';
        break;

    default:
        $out(trim(substr((string) file_get_contents(__FILE__), 0, 900)));
}
