<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\{Config,DB,Settings};
use ZipArchive;

final class BackupDelivery
{
    private const LIMIT=20971520;
    public static function daily(): string
    {
        $name=Backup::create();
        if (!Settings::get('backup_delivery')) return $name;
        self::send($name);
        return $name.' sent';
    }
    public static function send(string $name): void
    {
        Settings::flush();
        $cfg=json_decode((string)Settings::get('backup_delivery'),true);
        if (!$cfg || ($cfg['chat']??0)<=0 || strlen($cfg['pass']??'')<16 ||
            !DB::val("SELECT id FROM admins WHERE id=? AND telegram_id=? AND role='owner' AND is_active=1",[$cfg['owner'],$cfg['chat']]))
            throw new \DomainException('ارسال فعال نیست یا مشخصات مالک تغییر کرده است.');
        $src=Backup::path($name);
        $tmp=Backup::directory().'/'.bin2hex(random_bytes(16)).'.tmp';
        $error='ارسال انجام نشد. سقف فایل ۲۰ مگابایت است. نسخهٔ محلی محفوظ است.';
        if (filesize($src)>self::LIMIT) throw new \DomainException($error);
        try {
            $zip=new ZipArchive();
            if ($zip->open($tmp,ZipArchive::CREATE|ZipArchive::EXCL)!==true ||
                !$zip->addFile($src,$name) ||
                !$zip->setEncryptionName($name,ZipArchive::EM_AES_256,$cfg['pass']) ||
                !$zip->close() || filesize($tmp)>self::LIMIT) throw new \DomainException($error);
            $check=new ZipArchive();
            if ($check->open($tmp)!==true || ($check->statIndex(0)['encryption_method']??0)!==ZipArchive::EM_AES_256)
                throw new \DomainException($error);
            $check->close();
            $base=rtrim(Config::get('telegram.api_base','https://api.telegram.org'),'/');
            $ch=curl_init($base.'/bot'.Settings::get('bot_token').'/sendDocument');
            curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>90,
                CURLOPT_POSTFIELDS=>['chat_id'=>(string)$cfg['chat'],'protect_content'=>'true',
                'document'=>new \CURLFile($tmp,'application/zip','encrypted-'.$name)]]);
            $res=json_decode((string)curl_exec($ch),true);
            if (empty($res['ok'])) throw new \DomainException($error);
        } catch (\Throwable) {throw new \DomainException($error);}
        finally {unset($zip,$check); if (is_file($tmp)) unlink($tmp);}
    }
}
