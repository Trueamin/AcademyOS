<?php
declare(strict_types=1);
namespace App\Admin;
use App\Core\{DB,Settings,Totp,Security};

final class SessionAuth
{
    public static function authenticate(string $name,string $password,string $otp): ?array
    {
        $name=mb_substr(trim($name),0,40);
        DB::begin();
        try {
            $r=DB::row('SELECT * FROM admins WHERE username=? FOR UPDATE',[$name]);
            $hash=$r['password_hash']??'$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
            $ok= strlen($password)<=1024 && password_verify($password,$hash);
            if (!$r || !$r['is_active'] || ($r['locked_until'] && strtotime($r['locked_until'])>time())) {DB::commit();return null;}
            $secret=(string)Settings::get('admin_totp_'.$r['id'],'');
            $step=null;
            if ($secret!=='') {
                $step=Totp::match($secret,en_num(trim($otp)),$r['totp_last_step']===null?null:(int)$r['totp_last_step']);
                $ok=$ok&&$step!==null;
            }
            if (!$ok) {
                $fails=$r['locked_until']?1:(int)$r['failed_attempts']+1;
                DB::update('admins',['failed_attempts'=>$fails,'locked_until'=>$fails>=5?date('Y-m-d H:i:s',time()+600):null],'id=?',[$r['id']]);
                DB::commit();return null;
            }
            $data=['failed_attempts'=>0,'locked_until'=>null,'last_login_at'=>now(),'last_login_ip'=>client_ip()];
            if ($step!==null) $data['totp_last_step']=$step;
            if (password_needs_rehash($hash,PASSWORD_DEFAULT)) $data['password_hash']=password_hash($password,PASSWORD_DEFAULT);
            DB::update('admins',$data,'id=?',[$r['id']]);
            DB::commit();return $r;
        } catch (\Throwable $e) {DB::rollback();throw $e;}
    }
    public static function start(int $admin): void
    {
        session_regenerate_id(true);
        $_SESSION=[];$_SESSION['admin_id']=$admin;$_SESSION['last']=time();
        $_SESSION['auth_token']=bin2hex(random_bytes(32));
        DB::insert('admin_sessions',['token_hash'=>self::hash(),'admin_id'=>$admin,'ip'=>client_ip(),'expires_at'=>date('Y-m-d H:i:s',time()+86400)]);
    }
    public static function hash(): string
    {
        return hash('sha256',(string)($_SESSION['auth_token']??''));
    }
    public static function valid(int $admin): bool
    {
        if (empty($_SESSION['auth_token'])) return false;
        $h=self::hash();
        $row=DB::row("SELECT token_hash FROM admin_sessions WHERE token_hash=? AND admin_id=? AND expires_at>NOW() AND last_seen_at>NOW()-INTERVAL 2 HOUR",[$h,$admin]);
        if (!$row) return false;
        DB::update('admin_sessions',['last_seen_at'=>now()],'token_hash=?',[$h]);return true;
    }
    public static function revokeOthers(int $admin): void
    {
        DB::exec('DELETE FROM admin_sessions WHERE admin_id=? AND token_hash<>?',[$admin,self::hash()]);
    }
    public static function logout(): void
    {
        if (!empty($_SESSION['auth_token'])) DB::exec('DELETE FROM admin_sessions WHERE token_hash=?',[self::hash()]);
        $_SESSION=[]; session_destroy();
        $p=session_get_cookie_params();
        setcookie(session_name(),'', ['expires'=>time()-86400,'path'=>$p['path'],'secure'=>$p['secure'],'httponly'=>true,'samesite'=>'Strict']);
    }
}
