<?php
declare(strict_types=1);
namespace App\Admin;
use App\Core\{DB,Settings,Security};
use App\Services\{Shop,Reports,Backup,Broadcast};

final class Part3
{
    public static function number(string $key,int $min,int $max): int
    {
        $v=en_num(App::post($key));
        if (!ctype_digit($v)||strlen($v)>18||(int)$v<$min||(int)$v>$max) throw new \DomainException('عدد نامعتبر: '.$key);
        return (int)$v;
    }
    private static function code(string $key): string
    {
        $v=trim(App::post($key));
        if (!preg_match('/^[A-Za-z0-9_-]{1,40}$/D',$v)) throw new \DomainException('کد نامعتبر.');
        return $v;
    }
    public static function csv(string $filename,array $header,iterable $rows): never
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="'.$filename.'"');
        $f=fopen('php://output','wb'); fwrite($f,"\xEF\xBB\xBF");
        fputcsv($f,$header,',','"','');
        foreach($rows as $r) {
            $r=array_map(static fn($v)=>is_string($v)&&preg_match('/^[\s\x00-\x1f]*[=+@-]/u',$v)?"'".$v:$v,$r);
            fputcsv($f,array_values($r),',','"','');
        }
        fclose($f);exit;
    }
    public static function reports(string $a): void
    {
        $data=Reports::data();
        if ($a==='csv') {
            $rows=[];
            foreach($data['stats'] as $k=>$v) $rows[]=['stats',$k,$v,null,null,null];
            foreach($data['retention'] as $r) $rows[]=['retention','D'.$r['day'],$r['rate'],$r['eligible'],$r['returned'],null];
            foreach($data['funnel'] as $k=>$v) $rows[]=['funnel',$k,$v,null,null,null];
            foreach($data['popular'] as $r) $rows[]=['paths',$r['title'],$r['enrolled'],$r['completed'],null,null];
            foreach($data['cash'] as $k=>$v) $rows[]=['income',$k,$v,null,null,null];
            foreach($data['money'] as $r) $rows[]=['cash_day',$r['day'],$r['gross'],null,null,null];
            foreach($data['ai'] as $r) $rows[]=['ai_day',$r['day'],$r['requests'],$r['tokens_in'],$r['tokens_out'],$r['cost']];
            self::csv('academy-report.csv',['section','metric','value','eligible/completed/tokens_in','returned/tokens_out','cost_usd'],$rows);
        }
        App::view('reports',['title'=>'گزارش عملکرد آکادمی','d'=>$data]);
    }
    public static function shop(string $a): void
    {
        $tab=$_GET['tab']??'plans';
        if (!in_array($tab,['plans','coupons','transactions','subscriptions','settings'],true)) $tab='plans';
        if ($_SERVER['REQUEST_METHOD']==='POST') {
            try {
                $do=App::post('do'); $id=(int)App::post('id');
                switch($do) {
                    case 'settings':
                        $merchant=trim(App::post('merchant'));
                        if ($merchant!=='' && !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD',$merchant)) throw new \DomainException('شناسهٔ پذیرنده معتبر نیست.');
                        if ($merchant!=='') Settings::set('zarinpal_merchant',$merchant,true);
                        if (App::post('enabled')==='1'&&!Settings::get('zarinpal_merchant')) throw new \DomainException('شناسهٔ پذیرنده الزامی است.');
                        Settings::set('payment_enabled',App::post('enabled')==='1'?'1':'0');break;
                    case 'plan':
                        $title=Security::cleanText(App::post('title'),120);
                        if ($title==='') throw new \DomainException('عنوان الزامی است.');
                        $v=['code'=>self::code('code'),'title'=>$title,'description'=>Security::cleanText(App::post('description'),400),'price'=>self::number('price',1,100000000),'duration_days'=>self::number('duration_days',1,3650),'ai_daily_limit'=>self::number('ai_daily_limit',0,100000),'unlocks_all_paths'=>App::post('unlocks_all_paths')==='1'?1:0,'is_active'=>App::post('is_active')==='1'?1:0,'sort'=>self::number('sort',0,100000)];
                        if (DB::val('SELECT 1 FROM plans WHERE code=? AND id<>?',[$v['code'],$id])) throw new \DomainException('کد تکراری.');
                        if ($id) DB::update('plans',$v,'id=?',[$id]); else $id=DB::insert('plans',$v);
                        break;
                    case 'coupon':
                        $type=App::post('type');
                        if (!in_array($type,['percent','fixed'],true)) throw new \DomainException('نوع نامعتبر.');
                        $date=trim(App::post('valid_until'));
                        if ($date!=='') {
                            $dt=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$date);
                            if (!$dt||$dt->format('Y-m-d\TH:i')!==$date) throw new \DomainException('تاریخ انقضا نامعتبر.');
                            $date=$dt->format('Y-m-d H:i:s');
                        }
                        $v=['code'=>strtoupper(self::code('code')),'type'=>$type,'value'=>self::number('value',1,$type==='percent'?100:100000000),'max_uses'=>self::number('max_uses',0,1000000),'valid_until'=>$date?:null,'is_active'=>App::post('is_active')==='1'?1:0];
                        if (DB::val('SELECT 1 FROM coupons WHERE code=? AND id<>?',[$v['code'],$id])) throw new \DomainException('کد تکراری.');
                        if ($id) DB::update('coupons',$v,'id=?',[$id]); else $id=DB::insert('coupons',$v);
                        break;
                    case 'grant': Shop::grant(self::number('user_id',1,PHP_INT_MAX),App::post('kind'),self::number('item_id',1,PHP_INT_MAX));break;
                    case 'refund': Shop::refund($id,App::post('external_settled')==='1');break;
                    case 'cancel': Shop::cancelSubscription($id);break;
                    case 'pending_fail': if (App::post('confirmed_unpaid')!=='1') throw new \DomainException('تأیید دستی عدم پرداخت لازم است.'); Shop::cancelPending($id);break;
                    case 'verify':
                        $tx=DB::row("SELECT authority FROM transactions WHERE id=? AND gateway='zarinpal'",[$id]);
                        if (!$tx||!$tx['authority']) throw new \DomainException('تراکنش درگاهی یافت نشد.');
                        Shop::verify($tx['authority']);break;
                    default:throw new \DomainException('عملیات نامعتبر.');
                }
                App::audit('shop_'.$do,'shop',$id?:null);
                App::flash('ok','عملیات انجام شد.');
            } catch (\DomainException $e) { App::flash('err',$e->getMessage()); }
            App::redirect(App::url('shop',['tab'=>$tab]));
        }
        $filter=$_GET['status']??'all';
        if (!in_array($filter,['all','pending','paid','failed','refunded'],true)) $filter='all';
        $where=$filter==='all'?'1=1':'status=?';$params=$filter==='all'?[]:[$filter];
        $cols='id,user_id,kind,item_id,amount,discount,gateway,authority,ref_id,status,created_at,paid_at';
        if ($a==='csv') self::csv('transactions.csv',explode(',',$cols),DB::q("SELECT $cols FROM transactions WHERE $where ORDER BY id DESC",$params));
        $page=max(1,min(100000,(int)($_GET['page']??1)));$offset=($page-1)*50;
        $edit=(int)($_GET['edit']??0);
        App::view('shop',[
           'title'=>'فروشگاه و پرداخت','tab'=>$tab,'filter'=>$filter,'pg'=>$page,
           'plans'=>DB::all('SELECT * FROM plans ORDER BY sort,id'),'coupons'=>DB::all('SELECT * FROM coupons ORDER BY id DESC'),
           'plan'=>$tab==='plans'&&$edit?DB::row('SELECT * FROM plans WHERE id=?',[$edit]):null,
           'coupon'=>$tab==='coupons'&&$edit?DB::row('SELECT * FROM coupons WHERE id=?',[$edit]):null,
           'transactions'=>DB::all("SELECT * FROM transactions WHERE $where ORDER BY id DESC LIMIT 51 OFFSET $offset",$params),
           'subscriptions'=>DB::all("SELECT s.*,p.title FROM subscriptions s JOIN plans p ON p.id=s.plan_id ORDER BY s.id DESC LIMIT 51 OFFSET $offset"),
           'paths'=>DB::all('SELECT id,title FROM paths ORDER BY title'),
           'enabled'=>Settings::bool('payment_enabled'),'merchant'=>Settings::get('zarinpal_merchant')?Security::mask((string)Settings::get('zarinpal_merchant')):'',
        ]);
    }

    public static function backups(string $a): void
    {
        if ($_SERVER['REQUEST_METHOD']==='POST') {
            try {
                $do=App::post('do');
                if ($do==='challenge') {
                    unset($_SESSION['backup_check']);
                    $chat=self::number('chat',1,4503599627370495);
                    if (!Security::rateLimit('backup-check:'.App::$admin['id'],5,600) ||
                        !password_verify(App::post('password'),App::$admin['password_hash']))
                        throw new \DomainException('رمز مالک یا تعداد تلاش‌ها را بررسی کنید.');
                    $code=(string)random_int(100000,999999);
                    $r=\App\Bot\Telegram::fromSettings()->send($chat,'کد اتصال پشتیبان‌گیری مخصوص مالک است. آن را به کسی ندهید. '.$code);
                    if (empty($r['ok'])) throw new \DomainException('ارسال کد ناموفق بود. ابتدا ربات را شروع کنید.');
                    $_SESSION['backup_check']=[App::$admin['id'],$chat,hash('sha256',$code),time()+300];
                    App::flash('ok','کد اعتبارسنجی ارسال شد.');
                } elseif ($do==='enable_delivery') {
                    $v=$_SESSION['backup_check']??null;
                    unset($_SESSION['backup_check']);
                    $pass=App::post('archive_password');
                    if (!$v || $v[0]!==App::$admin['id'] || $v[3]<time() ||
                        !hash_equals($v[2],hash('sha256',en_num(App::post('code')))) ||
                        App::post('consent')!=='1' || mb_strlen($pass)<16 || strlen($pass)>256 ||
                        password_verify($pass,App::$admin['password_hash']))
                        throw new \DomainException('تأیید ناموفق بود. رمز جداگانه انتخاب کنید و کد جدید بگیرید.');
                    DB::begin();
                    try {
                        DB::update('admins',['telegram_id'=>$v[1]],'id=?',[$v[0]]);
                        Settings::set('backup_delivery',json_encode(['owner'=>$v[0],'chat'=>$v[1],'pass'=>$pass],JSON_THROW_ON_ERROR),true);
                        DB::commit();
                    } finally {DB::rollback();}
                    App::audit('backup_consent','settings');
                    App::flash('ok','ارسال رمزگذاری‌شده فعال شد.');
                } elseif ($do==='disable_delivery') {
                    unset($_SESSION['backup_check']);
                    Settings::set('backup_delivery',null);
                    App::audit('backup_disabled','settings');
                    App::flash('ok','ارسال متوقف شد.');
                } elseif ($do==='send_backup') {
                    \App\Services\BackupDelivery::send(Backup::create());
                    App::audit('backup_sent','backups');
                    App::flash('ok','نسخهٔ رمزگذاری‌شده ارسال شد.');
                } elseif ($do==='download') {

                    $name=DB::val('SELECT filename FROM backups WHERE id=?',[(int)App::post('id')]);
                    if (!$name) throw new \DomainException('بکاپ پیدا نشد.');
                    $path=Backup::path($name);
                    App::audit('backup_download','backups',App::post('id'));
                    header('Content-Type: application/zip');header('Content-Disposition: attachment; filename="'.$name.'"');header('Content-Length: '.filesize($path));readfile($path);exit;
                } elseif ($do==='create') {
                    $name=Backup::create();App::audit('backup_create','backups',null,$name);App::flash('ok','بکاپ ساخته شد.');
                } elseif ($do==='settings') {
                    Settings::set('backup_keep',(string)self::number('keep',1,90));Settings::set('backup_enabled',App::post('enabled')==='1'?'1':'0');App::audit('backup_settings','settings');App::flash('ok','تنظیمات ذخیره شد.');
                } else throw new \DomainException('عملیات نامعتبر.');
            } catch (\DomainException $e) {App::flash('err',$e->getMessage());}
            App::redirect(App::url('backups'));
        }
        App::view('backups',['title'=>'پشتیبان‌گیری','rows'=>DB::all('SELECT * FROM backups ORDER BY id DESC'),'keep'=>Settings::int('backup_keep',7),'enabled'=>Settings::bool('backup_enabled',true)]);
    }
    public static function broadcasts(string $a): void
    {
        if ($_SERVER['REQUEST_METHOD']==='POST') {
            try {
                if (App::post('do')!=='enqueue') throw new \DomainException('عملیات نامعتبر.');
                $id=Broadcast::enqueue((int)App::$admin['id'],App::post('message'),App::post('audience'));
                App::audit('broadcast_queue','broadcasts',$id);App::flash('ok','ارسال در صف قرار گرفت؛ کرون آن را پردازش می‌کند.');
            } catch (\DomainException $e) {App::flash('err',$e->getMessage());}
            App::redirect(App::url('broadcasts'));
        }
        $rows=DB::all("SELECT b.*,COUNT(q.user_id) total,COALESCE(SUM(q.status='pending'),0) pending,COALESCE(SUM(q.status='sending'),0) sending,COALESCE(SUM(q.status='sent'),0) sent,COALESCE(SUM(q.status='failed'),0) failed,COALESCE(SUM(q.status='skipped'),0) skipped FROM broadcasts b LEFT JOIN broadcast_queue q ON q.broadcast_id=b.id GROUP BY b.id ORDER BY b.id DESC LIMIT 50");
        App::view('broadcasts',['title'=>'ارسال همگانی','rows'=>$rows,'configured'=>!!Settings::get('bot_token')]);
    }
}
