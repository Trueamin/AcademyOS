<?php
declare(strict_types=1);
namespace App\Install;

use App\Bot\{I18n,Kernel,Telegram};
use App\Core\{Config,DB,Settings};

/** One-command fresh install; safe resume, never resets an existing owner. */
final class ConfigInstaller
{
    public static function https(): bool
    {
        return (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') ||
            (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }

    private static function error(string $message): void
    {
        if (PHP_SAPI === 'cli') fwrite(STDERR,$message."\n");
        else echo $message."\n";
    }

    public static function run(?string $webKey = null): int
    {
        $stage = 'configuration';
        $mutex = null; $locked = false;
        try {
            $cfg = require APP_ROOT . '/config/config.php';
            if (!is_array($cfg)) throw new \DomainException('config.php must return an array.');
            $setup = $cfg['setup'] ?? null;
            if (PHP_SAPI !== 'cli') {
                $expected = is_array($setup) ? ($setup['web_setup_key'] ?? '') : '';
                if (!self::https() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' ||
                    !is_string($expected) || strlen($expected)<24 || strlen($expected)>128 ||
                    $webKey===null || strlen($webKey)>128 || !hash_equals($expected,$webKey)) {
                    http_response_code(403);
                    self::error('[ERROR] Invalid installation key or insecure request.');
                    return 1;
                }
            }
            if ($setup === null && Config::installed()) {
                echo "[OK] Already installed. No settings changed.\n";
                return 0;
            }
            if (!is_array($setup)) throw new \DomainException('Complete the setup section in config/config.php.');
            foreach (Installer::requirements() as $name=>$requirement) {
                if (!$requirement['ok']) throw new \DomainException('Missing requirement: '.$name);
            }
            $db = $cfg['db'] ?? [];
            if (!is_array($db) || !preg_match('/^[A-Za-z0-9_]{1,64}$/D',(string)($db['name']??'')) ||
                !preg_match('/^[A-Za-z0-9_.:-]+$/D',(string)($db['host']??'')) ||
                trim((string)($db['user']??'')) === '' || !isset($db['pass']) ||
                !is_int($db['port']??null) || $db['port']<1 || $db['port']>65535)
                throw new \DomainException('Complete db host, port, name, user and pass in config.php.');
            $base = rtrim((string)($cfg['base_url']??''),'/');
            if (!preg_match('~^https://[A-Za-z0-9.\-]+(?::[0-9]{1,5})?(?:/[A-Za-z0-9_./-]*)?$~D',$base) || !filter_var($base,FILTER_VALIDATE_URL))
                throw new \DomainException('Set base_url to the public HTTPS address.');
            $name = (string)($setup['owner_username']??'');
            $password = (string)($setup['owner_password']??'');
            $token = (string)($setup['bot_token']??'');
            if (!preg_match('/^[a-zA-Z0-9_.-]{3,40}$/D',$name) || strlen($password)<12 || strlen($password)>72 || str_contains($password,"\0"))
                throw new \DomainException('Owner username must have 3-40 allowed characters; password 12-72 bytes.');
            if (!preg_match('/^\d{6,}:[A-Za-z0-9_-]{30,}$/D',$token)) throw new \DomainException('Set bot_token from BotFather.');
            if (isset($setup['install_cron']) && !is_bool($setup['install_cron'])) throw new \DomainException('install_cron must be true or false.');
            $key = (string)($cfg['app_key']??'');
            if ($key!=='' && strlen((string)base64_decode($key,true))!==32)
                throw new \DomainException('Use an empty app_key for a fresh install or retain the existing 32-byte base64 key.');

            $stage = 'installation lock';
            $mutex=fopen(APP_ROOT.'/storage/install.mutex','c');
            if (!$mutex || !flock($mutex,LOCK_EX|LOCK_NB)) throw new \DomainException('Another installation is running.');
            $stage = 'database connection';
            // Shared hosting commonly denies CREATE DATABASE. Connect to the provisioned database directly.
            $pdo=DB::connect($db); DB::setPdo($pdo);
            $stage = 'database installation lock';
            $lockName='academy_setup_'.substr(hash('sha256',$db['name']),0,40);
            $locked=(int)DB::val('SELECT GET_LOCK(?,0)',[$lockName])===1;
            if (!$locked) throw new \DomainException('Another setup is running on this database.');
            $stage = 'database ownership';
            $pending=APP_ROOT.'/storage/setup.pending';
            $fingerprint=static fn(string $k): string => hash('sha256',json_encode([$db['host'],$db['port'],$db['name'],$db['user'],$k],JSON_THROW_ON_ERROR));
            $resume=is_file($pending) && $key!=='' && hash_equals(trim((string)file_get_contents($pending)),$fingerprint($key));
            if (!$resume && (Config::installed() || is_file($pending) || DB::val('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')>0))
                throw new \DomainException('Existing database or installation detected. Use the upgrade instructions; do not overwrite app_key.');

            $stage = 'save configuration and generated key';
            if ($key==='') $key=Installer::randomKey();
            $cfg['app_key']=$key; $cfg['base_url']=$base; $cfg['debug']=false;
            Installer::writeConfig($cfg,true);
            Config::load($cfg);
            if (!$resume && file_put_contents($pending,$fingerprint($key),LOCK_EX)===false) throw new \RuntimeException('Cannot save resume state.');
            chmod($pending,0600);

            $stage = 'schema and seed';
            $n=Installer::importSchema($pdo);
            // Seed content in one transaction so a failed seed cannot leave half an exercise set.
            DB::begin();
            try {
                $seed=\App\Seed\Seeder::run(false);
                Settings::set('activity_since',(string)Settings::get('activity_since',date('Y-m-d')));
                $owner=DB::row('SELECT id,username,role,is_active FROM admins ORDER BY id LIMIT 1');
                if (!$owner) {
                    DB::insert('admins',['username'=>$name,'password_hash'=>password_hash($password,PASSWORD_DEFAULT),'display_name'=>$name,'role'=>'owner','is_active'=>1]);
                } elseif ($owner['username']!==$name || $owner['role']!=='owner' || !$owner['is_active']) {
                    throw new \DomainException('An owner already exists. Setup will not change existing accounts.');
                }
                if (!Settings::get('webhook_secret')) Settings::set('webhook_secret',bin2hex(random_bytes(24)),true);
                DB::commit();
            } finally {DB::rollback();}
            echo "[OK] Database schema ($n statements), lessons and owner ready.\n";
            $stage = 'Telegram getMe (check token and outbound HTTPS)';
            $tg=new Telegram($token);
            $me=$tg->call('getMe');
            if (empty($me['ok']) || empty($me['result']['username'])) throw new \RuntimeException('Telegram getMe failed.');
            Settings::set('bot_token',$token,true);
            Settings::set('bot_username',(string)$me['result']['username']);
            Installer::lock();
            $stage = 'Telegram webhook (check public HTTPS URL and port)';
            if (empty($tg->setWebhook($base.'/webhook.php',(string)Settings::get('webhook_secret'))['ok'])) throw new \RuntimeException('Webhook registration failed.');
            $stage = 'Telegram commands';
            new Kernel($tg); I18n::select(['language_code'=>'fa']);
            if (empty($tg->setCommands(Kernel::allCommands())['ok'])) throw new \RuntimeException('Command registration failed.');
            echo "[OK] Telegram webhook and commands registered.\n";

            $stage = 'cron';
            $wantCron=$setup['install_cron']??true;
            // The web PHP binary may be FPM/LSAPI. Never schedule it as a CLI job.
            $cronOk=PHP_SAPI==='cli' && $wantCron && CronInstaller::register();
            $phpCli = PHP_SAPI==='cli' ? PHP_BINARY : ($setup['cron_php'] ?? '/usr/local/bin/php');
            if (!is_string($phpCli) || !preg_match('~^/[A-Za-z0-9_./-]+$~D',$phpCli)) $phpCli='/usr/local/bin/php';
            if ($cronOk) echo "[OK] Cron scheduled every 5 minutes.\n";
            else echo "[WARN] Cron not installed automatically. Add this job to hosting Cron Jobs:\n".CronInstaller::line($phpCli)."\n";

            $stage = 'final configuration';
            unset($cfg['setup']); // remove plaintext owner password and BotFather token from config
            Installer::writeConfig($cfg,true);
            Config::load($cfg);
            unlink($pending);
            echo "[OK] Installation finished. Admin: ".$base."/admin/\n";
            echo "Open your bot and send /start. Keep config.php private and app_key unchanged.\n";
            return 0;
        } catch (\DomainException $e) {
            self::error("[ERROR] ".$e->getMessage());
            return 1;
        } catch (\PDOException $e) {
            // Report only a numeric driver code and a fixed message; never echo connection secrets.
            $code = (int)($e->errorInfo[1] ?? 0);
            $hint = match ($code) {
                1044, 1142, 1143, 1227 => 'دسترسی کاربر دیتابیس کافی نیست. در cPanel مجوزهای همان دیتابیس را بررسی کنید.',
                1045, 1698 => 'نام کاربر یا رمز دیتابیس صحیح نیست یا ورود این کاربر مجاز نیست. db.user و db.pass را بررسی کنید.',
                1049 => 'دیتابیس پیدا نشد. db.name باید نام کامل دیتابیس همراه پیشوند cPanel باشد.',
                2002, 2003, 2005 => 'اتصال به سرور دیتابیس برقرار نشد. db.host و db.port را بررسی کنید.',
                1064 => 'سرور MySQL دستور SQL را نپذیرفت. نسخه و سازگاری MySQL/MariaDB را بررسی کنید.',
                1298 => 'تنظیم منطقه زمانی دیتابیس پذیرفته نشد.',
                default => 'تنظیمات و مجوزهای دیتابیس و نسخه MySQL/MariaDB را بررسی کنید.',
            };
            self::error("[ERROR] $stage (MySQL $code) — $hint");
            return 1;
        } catch (\Throwable $e) {
            // Diagnostic metadata only. Never print the original exception text, stack trace or credentials.
            $kind = (new \ReflectionClass($e))->getShortName();
            $severity = $e instanceof \ErrorException ? ' severity='.$e->getSeverity() : '';
            $hint = $e instanceof \ErrorException && in_array($e->getSeverity(), [E_DEPRECATED, E_USER_DEPRECATED], true)
                ? ' — هشدار سازگاری نسخه PHP؛ PHP 8.2/8.3/8.4 را امتحان کنید.'
                : '';
            self::error("[ERROR] Setup stopped at: $stage. PHP ".PHP_VERSION." — ".$kind.$severity." @ ".basename($e->getFile()).":".$e->getLine().$hint);
            return 1;
        } finally {
            if ($locked) try {DB::val('SELECT RELEASE_LOCK(?)',[$lockName]);} catch (\Throwable) {}
            if (is_resource($mutex)) fclose($mutex);
        }
    }
}
