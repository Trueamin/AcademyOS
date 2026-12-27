<?php
declare(strict_types=1);
namespace App\Admin;
use App\Core\{DB,Security,Settings,Totp};
final class Accounts
{
    private static function password(string $password): string
    {
        if (strlen($password)<12||strlen($password)>72) throw new \DomainException('رمز باید ۱۲ تا ۷۲ بایت باشد.');
        return password_hash($password,PASSWORD_DEFAULT);
    }
    public static function manage(string $a): void
    {
        if ($_SERVER['REQUEST_METHOD']==='POST') {
            try {
                $do=App::post('do');$id=(int)App::post('id');$me=(int)App::$admin['id'];
                DB::begin();
                DB::all("SELECT id FROM admins WHERE role='owner' ORDER BY id FOR UPDATE");
                $r=$id?DB::row('SELECT * FROM admins WHERE id=? FOR UPDATE',[$id]):null;
                if ($id&&!$r) throw new \DomainException('مدیر یافت نشد.');
                if ($do==='save') {
                    $name=trim(App::post('username'));$role=App::post('role');$active=App::post('active')==='1'?1:0;
                    if (!preg_match('/^[A-Za-z0-9_.-]{3,40}$/D',$name)||!in_array($role,['owner','admin','editor','support'],true)) throw new \DomainException('نام کاربری یا نقش نامعتبر.');
                    if ($id===$me && ($role!=='owner'||!$active)) throw new \DomainException('نقش یا وضعیت حساب مالک جاری قابل تغییر نیست.');
                    if (DB::val('SELECT 1 FROM admins WHERE username=? AND id<>?',[$name,$id])) throw new \DomainException('نام کاربری تکراری.');
                    $v=['username'=>$name,'display_name'=>Security::cleanText(App::post('display_name'),80),'role'=>$role,'is_active'=>$active];
                    $pw=App::post('password');
                    if ($pw!==''||!$id) $v['password_hash']=self::password($pw);
                    if ($id) {
                        DB::update('admins',$v,'id=?',[$id]);
                        if ($pw!==''||$r['role']!==$role||(int)$r['is_active']!==$active) {
                            if ($id===$me) SessionAuth::revokeOthers($id);
                            else DB::exec('DELETE FROM admin_sessions WHERE admin_id=?',[$id]);
                        }
                    } else $id=DB::insert('admins',$v);
                } elseif ($do==='delete') {
                    if (!$r||$id===$me) throw new \DomainException('حساب جاری قابل حذف نیست.');
                    DB::exec('DELETE FROM admin_sessions WHERE admin_id=?',[$id]);
                    DB::exec('DELETE FROM admins WHERE id=?',[$id]);
                    Settings::set('admin_totp_'.$id,null,true);
                } elseif ($do==='unlock') {
                    if (!$r) throw new \DomainException('مدیر یافت نشد.');
                    DB::update('admins',['failed_attempts'=>0,'locked_until'=>null],'id=?',[$id]);
                } elseif ($do==='revoke') {
                    DB::exec('DELETE FROM admin_sessions WHERE token_hash=? AND token_hash<>?',[App::post('hash'),SessionAuth::hash()]);
                } else throw new \DomainException('عملیات نامعتبر.');
                DB::commit();App::audit('admin_'.$do,'admins',$id?:null);App::flash('ok','عملیات انجام شد.');
            } catch (\DomainException $e) {DB::rollback();App::flash('err',$e->getMessage());}
            catch (\Throwable $e) {DB::rollback();throw $e;}
            App::redirect(App::url('admins'));
        }
        $id=(int)($_GET['edit']??0);
        $fields='id,username,display_name,role,is_active,failed_attempts,locked_until,last_login_at';
        App::view('admins',['title'=>'مدیریت مدیران','rows'=>DB::all("SELECT $fields FROM admins ORDER BY id"),'edit'=>$id?DB::row("SELECT $fields FROM admins WHERE id=?",[$id]):null,
        'sessions'=>DB::all("SELECT s.*,a.username FROM admin_sessions s JOIN admins a ON a.id=s.admin_id WHERE s.expires_at>NOW() AND s.last_seen_at>NOW()-INTERVAL 2 HOUR ORDER BY s.last_seen_at DESC")]);
    }
    public static function account(string $a): void
    {
        $id=(int)App::$admin['id'];
        $key='admin_totp_'.$id;
        if ($_SERVER['REQUEST_METHOD']==='POST') {
            try {
                $do=App::post('do');
                if ($do==='revoke') {
                    DB::exec('DELETE FROM admin_sessions WHERE admin_id=? AND token_hash=? AND token_hash<>?',[$id,App::post('hash'),SessionAuth::hash()]);
                } elseif ($do==='revoke_all') {
                    SessionAuth::revokeOthers($id);
                } else {
                    if (!Security::rateLimit('account:'.$id,8,600)) throw new \DomainException('تعداد تلاش‌ها زیاد است.');
                    DB::begin();
                    $row=DB::row('SELECT * FROM admins WHERE id=? FOR UPDATE',[$id]);
                    if (!password_verify(App::post('password'),$row['password_hash'])) throw new \DomainException('رمز فعلی اشتباه است.');
                    $secret=(string)Settings::get($key,'');
                    if ($do==='generate') {
                        if ($secret!=='') throw new \DomainException('ابتدا TOTP فعلی را غیرفعال کنید.');
                        $_SESSION['totp_pending']=['secret'=>Totp::secret(),'expires'=>time()+600];
                    } elseif ($do==='enable') {
                        $pending=$_SESSION['totp_pending']??[];
                        if ($secret!==''||($pending['expires']??0)<time()) throw new \DomainException('درخواست فعال‌سازی منقضی یا نامعتبر است.');
                        $step=Totp::match($pending['secret'],en_num(trim(App::post('otp'))));
                        if ($step===null) throw new \DomainException('کد تأیید نامعتبر.');
                        Settings::set($key,$pending['secret'],true);
                        DB::update('admins',['totp_last_step'=>$step],'id=?',[$id]);
                        unset($_SESSION['totp_pending']);SessionAuth::revokeOthers($id);
                    } elseif ($do==='disable'||$do==='password') {
                        if ($secret!=='') {
                            $step=Totp::match($secret,en_num(trim(App::post('otp'))),$row['totp_last_step']===null?null:(int)$row['totp_last_step']);
                            if ($step===null) throw new \DomainException('کد تأیید نامعتبر یا قبلاً استفاده شده است.');
                            DB::update('admins',['totp_last_step'=>$step],'id=?',[$id]);
                        }
                        if ($do==='disable') {Settings::set($key,null,true);DB::update('admins',['totp_last_step'=>null],'id=?',[$id]);}
                        else DB::update('admins',['password_hash'=>self::password(App::post('new_password'))],'id=?',[$id]);
                        SessionAuth::revokeOthers($id);
                    } else throw new \DomainException('عملیات نامعتبر.');
                    DB::commit();
                }
                App::audit('account_'.$do,'admins',$id);App::flash('ok','عملیات انجام شد.');
            } catch (\DomainException $e) {DB::rollback();App::flash('err',$e->getMessage());}
            catch (\Throwable $e) {DB::rollback();throw $e;}
            App::redirect(App::url('account'));
        }
        $pending=$_SESSION['totp_pending']??[];
        App::view('account',['title'=>'امنیت حساب','enabled'=>!!Settings::get($key),'pending'=>($pending['expires']??0)>time()?$pending['secret']:null,
        'sessions'=>DB::all("SELECT * FROM admin_sessions WHERE admin_id=? AND expires_at>NOW() AND last_seen_at>NOW()-INTERVAL 2 HOUR ORDER BY last_seen_at DESC",[$id])]);
    }
}
