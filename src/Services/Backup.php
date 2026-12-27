<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\{Config,DB,Settings};
use ZipArchive;

/** Versioned, data-only dump: no SQL from the archive is ever executed. Restore to a migrated schema. */
final class Backup
{
    private const EXCLUDE=['backups','admin_sessions','api_tokens']; // files/catalog are local; authenticated sessions must not be resurrected.
    public static function directory(): string {return APP_ROOT.'/storage/backups';}
    private static function tables(): array
    {
        $tables=DB::col("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME");
        return array_values(array_filter($tables,fn($t)=>!in_array($t,self::EXCLUDE,true)));
    }
    private static function ident(string $s): string
    {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D',$s)) throw new \RuntimeException('Unexpected schema identifier.');
        return '`'.$s.'`';
    }
    private static function keyFingerprint(): string {return hash('sha256','academy-backup:'.(string)Config::get('app_key'));}
    private static function lock(): void
    {
        if ((int)DB::val("SELECT GET_LOCK('academy_backup_restore',0)")!==1) throw new \DomainException('عملیات بکاپ دیگری در حال اجراست.');
    }
    private static function unlock(): void {DB::val("SELECT RELEASE_LOCK('academy_backup_restore')");}
    public static function create(): string
    {
        self::lock(); $tmp=null; $zipPath=null; $f=null; $zip=null;
        try {
            $dir=self::directory();
            if (!is_dir($dir) && !mkdir($dir,0700,true)) throw new \RuntimeException('Cannot create backup directory.');
            $name='academy-'.date('Ymd-His').'-'.bin2hex(random_bytes(5)).'.zip'; $zipPath=$dir.'/'.$name;
            $tmp=$dir.'/'.bin2hex(random_bytes(12)).'.tmp';
            $f=fopen($tmp,'xb'); chmod($tmp,0600);
            DB::pdo()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            DB::begin();
            $manifest=['format'=>'academy-data-v1','key'=>self::keyFingerprint(),'tables'=>[],'created_at'=>now()];
            foreach (self::tables() as $table) {
                $cols=DB::col('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',[$table]);
                $manifest['tables'][$table]=['columns'=>$cols,'rows'=>0];
                // Consistent snapshot, deterministic primary/first column ordering; chunked to bound memory.
                $pk=DB::col("SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX",[$table]);
                $order=implode(',',array_map([self::class,'ident'],$pk?:$cols));
                $offset=0;
                do {
                    $rows=DB::all('SELECT * FROM '.self::ident($table)." ORDER BY $order LIMIT 200 OFFSET $offset");
                    foreach ($rows as $r) {
                        $line=json_encode([$table,array_values($r)],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
                        if (fwrite($f,$line)!==strlen($line)) throw new \RuntimeException('Backup write failed.');
                    }
                    $offset+=count($rows);
                } while (count($rows)===200);
                $manifest['tables'][$table]['rows']=$offset;
            }
            DB::commit(); fclose($f); $f=null;
            $manifest['sha256']=hash_file('sha256',$tmp);
            $zip=new ZipArchive();
            if ($zip->open($zipPath,ZipArchive::CREATE|ZipArchive::EXCL)!==true) throw new \RuntimeException('Cannot create zip.');
            if (!$zip->addFile($tmp,'data.jsonl') || !$zip->addFromString('manifest.json',json_encode($manifest,JSON_THROW_ON_ERROR)) || !$zip->close()) throw new \RuntimeException('Cannot finish zip.');
            $zip=null; chmod($zipPath,0600); clearstatcache(true,$zipPath);
            DB::insert('backups',['filename'=>$name,'size_bytes'=>filesize($zipPath)]);
            $zipPath=null; // registered successfully
            self::prune();
            return $name;
        } finally {
            DB::rollback();
            if (is_resource($f)) fclose($f);
            if ($zip instanceof ZipArchive) @$zip->close();
            if ($tmp && is_file($tmp)) @unlink($tmp);
            if ($zipPath && is_file($zipPath)) @unlink($zipPath);
            self::unlock();
        }
    }
    public static function path(string $name): string
    {
        if (!preg_match('/^academy-[0-9]{8}-[0-9]{6}-[a-f0-9]{10}\.zip$/D',$name)) throw new \DomainException('نام بکاپ نامعتبر.');
        $p=self::directory().'/'.$name;
        if (!is_file($p)||is_link($p)) throw new \DomainException('فایل بکاپ یافت نشد.');
        return $p;
    }
    private static function prune(): void
    {
        $n=max(1,min(90,Settings::int('backup_keep',7)));
        foreach (array_slice(DB::all('SELECT id,filename FROM backups ORDER BY id DESC'),$n) as $r) {
            try { $p=self::path($r['filename']); if (!unlink($p)) continue; } catch (\DomainException) {}
            DB::exec('DELETE FROM backups WHERE id=?',[$r['id']]);
        }
    }
    public static function restore(string $file): void
    {
        if (PHP_SAPI!=='cli') throw new \DomainException('Restore is CLI only.');
        self::lock(); $zip=new ZipArchive(); $stream=null; $opened=false;
        try {
            if ($zip->open($file,ZipArchive::RDONLY)!==true) throw new \DomainException('Invalid backup archive.');
            $opened=true;
            $raw=$zip->getFromName('manifest.json',1024*1024);
            $m=is_string($raw)?json_decode($raw,true):null;
            if (($m['format']??null)!=='academy-data-v1'||!hash_equals(self::keyFingerprint(),(string)($m['key']??''))||!is_array($m['tables']??null)) throw new \DomainException('Backup format or app_key does not match.');
            $tables=self::tables();
            if ($tables!==array_keys($m['tables'])) throw new \DomainException('Schema differs; migrate before restoring.');
            foreach ($tables as $t) {
                $cols=DB::col('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',[$t]);
                if ($cols!==$m['tables'][$t]['columns']) throw new \DomainException('Columns differ: '.$t);
            }
            $stream=$zip->getStream('data.jsonl');
            if (!$stream) throw new \DomainException('Missing backup data.');
            $hash=hash_init('sha256'); $seen=array_fill_keys($tables,0);
            DB::begin();
            foreach (array_reverse($tables) as $t) DB::exec('DELETE FROM '.self::ident($t));
            DB::exec('DELETE FROM admin_sessions');
            DB::exec('DELETE FROM api_tokens');
            while (($line=fgets($stream,32*1024*1024))!==false) {
                hash_update($hash,$line);
                $v=json_decode($line,true,512,JSON_THROW_ON_ERROR);
                if (!is_array($v)||count($v)!==2||!is_string($v[0])||!isset($seen[$v[0]])||!is_array($v[1])||count($v[1])!==count($m['tables'][$v[0]]['columns'])) throw new \DomainException('Malformed backup row.');
                DB::insert($v[0],array_combine($m['tables'][$v[0]]['columns'],$v[1]));
                $seen[$v[0]]++;
            }
            if (!hash_equals((string)$m['sha256'],hash_final($hash))) throw new \DomainException('Backup checksum mismatch.');
            foreach ($seen as $t=>$n) if ($n!==$m['tables'][$t]['rows']) throw new \DomainException('Row count mismatch.');
            DB::exec("DELETE FROM settings WHERE `key`='backup_delivery'");
            DB::commit(); Settings::flush();
        } finally {
            DB::rollback(); if (is_resource($stream)) fclose($stream); if ($opened) $zip->close(); self::unlock();
        }
    }
}
