<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DB;
use App\Core\Settings;
use App\Bot\Telegram;
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\ZarinpalGateway;

final class Shop
{
    public static function gateway(): PaymentGateway { return new ZarinpalGateway(); }

    private static function userLock(int $uid): array
    {
        $u=DB::row('SELECT * FROM users WHERE id=? FOR UPDATE',[$uid]);
        if (!$u) throw new \DomainException(\App\Bot\I18n::get('ui485'));
        return $u;
    }
    /** Products and prices are always resolved on the server. All amounts are integer toman. */
    public static function quote(string $kind,int $id,string $coupon='',bool $lock=false): array
    {
        $row=match($kind) {
            'plan'=>DB::row('SELECT * FROM plans WHERE id=? AND is_active=1',[$id]),
            'path'=>DB::row("SELECT * FROM paths WHERE id=? AND status='published' AND is_free=0 AND EXISTS (SELECT 1 FROM chapters c JOIN lessons l ON l.chapter_id=c.id WHERE c.path_id=paths.id AND c.status='published' AND l.status='published')",[$id]),
            'wallet_topup'=>$id>=1000 && $id<=100000000 ? ['title'=>\App\Bot\I18n::get('ui486'),'price'=>$id]:null,
            default=>null,
        };
        if (!$row || (int)$row['price']<=0 || (int)$row['price']>100000000) throw new \DomainException(\App\Bot\I18n::get('ui487'));
        $price=(int)$row['price']; $discount=0; $cid=null;
        if ($coupon!=='') {
            if ($kind==='wallet_topup') throw new \DomainException(\App\Bot\I18n::get('ui488'));
            $cp=DB::row("SELECT * FROM coupons WHERE code=? AND is_active=1 AND (valid_until IS NULL OR valid_until>NOW())".($lock?' FOR UPDATE':''),[strtoupper(trim($coupon))]);
            if (!$cp || ((int)$cp['max_uses']>0 && (int)$cp['used_count'] >= (int)$cp['max_uses'])) throw new \DomainException(\App\Bot\I18n::get('ui489'));
            $cid=(int)$cp['id'];
            $discount=min($price,$cp['type']==='percent'?intdiv($price*min(100,(int)$cp['value']),100):(int)$cp['value']);
        }
        return ['title'=>$row['title'],'amount'=>$price-$discount,'discount'=>$discount,'coupon_id'=>$cid,'duration_days'=>(int)($row['duration_days']??0)];
    }
    public static function purchase(int $uid,string $kind,int $id,string $coupon,string $method,string $key,?PaymentGateway $gateway=null,?int $expectedAmount=null): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/',$key) || !in_array($method,['wallet','zarinpal'],true)) throw new \DomainException(\App\Bot\I18n::get('ui490'));
        DB::begin();
        try {
            $u=self::userLock($uid);
            if ($u['is_banned'] || $u['onboarding_step']!=='done') throw new \DomainException(\App\Bot\I18n::get('ui491'));
            $old=DB::row('SELECT * FROM transactions WHERE order_key=? FOR UPDATE',[$key]);
            if ($old) {
                if ((int)$old['user_id']!==$uid) throw new \DomainException(\App\Bot\I18n::get('ui492'));
                DB::commit(); return $old;
            }
            if ($kind==='path' && DB::val('SELECT 1 FROM user_path_access WHERE user_id=? AND path_id=?',[$uid,$id])) throw new \DomainException(\App\Bot\I18n::get('ui493'));
            $q=self::quote($kind,$id,$coupon,true);
            if ($expectedAmount!==null && $expectedAmount!==$q['amount']) throw new \DomainException(\App\Bot\I18n::get('ui494'));
            if ($kind==='wallet_topup' && $method==='wallet') throw new \DomainException(\App\Bot\I18n::get('ui495'));
            if ($q['amount']===0) $method='wallet';
            if ($method==='wallet' && (int)$u['wallet_balance']<$q['amount']) throw new \DomainException(\App\Bot\I18n::get('ui496'));
            $tx=['user_id'=>$uid,'kind'=>$kind,'item_id'=>$kind==='wallet_topup'?null:$id,'amount'=>$q['amount'],'discount'=>$q['discount'],'coupon_id'=>$q['coupon_id'],'gateway'=>$method,'status'=>'pending','order_key'=>$key,'meta'=>json_enc(['title'=>$q['title'],'duration_days'=>$q['duration_days']])];
            $tx['id']=DB::insert('transactions',$tx);
            if ($q['coupon_id']) DB::exec('UPDATE coupons SET used_count=used_count+1 WHERE id=?',[$q['coupon_id']]);
            if ($method==='wallet') {
                self::wallet($uid,-$q['amount'],'purchase',(string)$tx['id']);
                self::activate($tx,'wallet-'.$tx['id']);
            } else {
                $authority=($gateway??self::gateway())->request($q['amount'],base_url('pay/callback.php'),'Academy order '.$tx['id']);
                DB::update('transactions',['authority'=>$authority],'id=?',[$tx['id']]);
            }
            DB::commit();
            return DB::row('SELECT * FROM transactions WHERE id=?',[$tx['id']]);
        } catch (\Throwable $e) { DB::rollback(); throw $e; }
    }

    /** Callback is only a locator. The trusted gateway confirms the stored amount and authority. */
    public static function verify(string $authority,?PaymentGateway $gateway=null): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{10,100}$/',$authority)) throw new \DomainException(\App\Bot\I18n::get('ui497'));
        $uid=DB::val("SELECT user_id FROM transactions WHERE authority=? AND gateway='zarinpal'",[$authority]);
        if (!$uid) throw new \DomainException(\App\Bot\I18n::get('ui498'));
        DB::begin();
        try {
            self::userLock((int)$uid);
            $tx=DB::row("SELECT * FROM transactions WHERE authority=? AND gateway='zarinpal' FOR UPDATE",[$authority]);
            if ($tx['status']==='paid') { DB::commit(); return $tx; }
            if ($tx['status']!=='pending') throw new \DomainException(\App\Bot\I18n::get('ui499'));
            $ref=($gateway??self::gateway())->verify((int)$tx['amount'],$authority);
            self::activate($tx,$ref);
            DB::commit();
            return DB::row('SELECT * FROM transactions WHERE id=?',[$tx['id']]);
        } catch (\Throwable $e) { DB::rollback(); throw $e; }
    }
    /** All wallet mutations occur under a transaction and a locked user row. */
    private static function wallet(int $uid,int $delta,string $type,string $ref): void
    {
        $balance=(int)self::userLock($uid)['wallet_balance']+$delta;
        if ($balance<0) throw new \DomainException(\App\Bot\I18n::get('ui496'));
        if (!$delta) return;
        DB::update('users',['wallet_balance'=>$balance],'id=?',[$uid]);
        DB::insert('wallet_tx',['user_id'=>$uid,'amount'=>$delta,'balance_after'=>$balance,'type'=>$type,'ref'=>$ref]);
    }
    private static function activate(array $tx,string $ref): void
    {
        $uid=(int)$tx['user_id']; $id=(int)$tx['id'];
        if ($tx['kind']==='wallet_topup') {
            self::wallet($uid,(int)$tx['amount'],'topup',(string)$id);
        } elseif ($tx['kind']==='path') {
            if (DB::val('SELECT 1 FROM user_path_access WHERE user_id=? AND path_id=?',[$uid,$tx['item_id']])) {
                // A concurrent gateway purchase must not lose the user's money.
                self::wallet($uid,(int)$tx['amount'],'duplicate_credit',(string)$id);
                $meta=json_dec($tx['meta']); $meta['duplicate_credit']=true;
                DB::update('transactions',['meta'=>json_enc($meta)],'id=?',[$id]);
            } else {
                DB::insert('user_path_access',['user_id'=>$uid,'path_id'=>$tx['item_id'],'source'=>'purchase']);
            }
        } else {
            self::subscription($uid,(int)$tx['item_id'],(int)(json_dec($tx['meta'])['duration_days']??0),$id);
        }
        DB::update('transactions',['status'=>'paid','paid_at'=>now(),'ref_id'=>$ref],'id=?',[$id]);
    }
    private static function subscription(int $uid,int $plan,int $days,?int $tx): void
    {
        if ($days<1 || $days>3650 || !DB::val('SELECT 1 FROM plans WHERE id=?',[$plan])) throw new \DomainException(\App\Bot\I18n::get('ui500'));
        $end=DB::val("SELECT MAX(ends_at) FROM subscriptions WHERE user_id=? AND plan_id=? AND status='active' AND ends_at>NOW()",[$uid,$plan]);
        $start=max(time(),$end?strtotime($end):0);
        DB::insert('subscriptions',['user_id'=>$uid,'plan_id'=>$plan,'starts_at'=>now(),'ends_at'=>date('Y-m-d H:i:s',strtotime("+$days days",$start)),'transaction_id'=>$tx]);
    }
    public static function grant(int $uid,string $kind,int $item): void
    {
        DB::begin();
        try {
            self::userLock($uid);
            if ($kind==='path' && DB::val('SELECT 1 FROM paths WHERE id=?',[$item])) DB::insert('user_path_access',['user_id'=>$uid,'path_id'=>$item,'source'=>'admin'],true);
            elseif ($kind==='plan') self::subscription($uid,$item,(int)DB::val('SELECT duration_days FROM plans WHERE id=?',[$item]),null);
            else throw new \DomainException(\App\Bot\I18n::get('ui501'));
            DB::commit();
        } catch (\Throwable $e) { DB::rollback(); throw $e; }
    }
    /** Refund a purchased item into internal wallet, not a bank refund. Topup reversal requires external settlement first. */
    public static function refund(int $id,bool $externalSettled=false): void
    {
        $uid=(int)DB::val('SELECT user_id FROM transactions WHERE id=?',[$id]);
        DB::begin();
        try {
            self::userLock($uid);
            $tx=DB::row('SELECT * FROM transactions WHERE id=? FOR UPDATE',[$id]);
            if (!$tx || $tx['status']!=='paid') throw new \DomainException(\App\Bot\I18n::get('ui502'));
            $meta=json_dec($tx['meta']);
            if ($tx['kind']==='wallet_topup') {
                if (!$externalSettled) throw new \DomainException(\App\Bot\I18n::get('ui503'));
                self::wallet($uid,-(int)$tx['amount'],'topup_reversal',(string)$id);
            } elseif (!empty($meta['duplicate_credit'])) {
                throw new \DomainException(\App\Bot\I18n::get('ui504'));
            } else {
                if ($tx['kind']==='plan') {
                    // A renewed row includes the previous paid days in its end date.
                    if (DB::val("SELECT 1 FROM subscriptions s JOIN subscriptions n ON n.user_id=s.user_id AND n.plan_id=s.plan_id AND n.id>s.id WHERE s.transaction_id=? AND s.status='active' AND n.status='active' AND n.ends_at>NOW() LIMIT 1",[$id])) throw new \DomainException(\App\Bot\I18n::get('ui505'));
                    DB::exec("UPDATE subscriptions SET status='cancelled' WHERE transaction_id=?",[$id]);
                }
                else DB::exec("DELETE FROM user_path_access WHERE user_id=? AND path_id=? AND source='purchase'",[$uid,$tx['item_id']]);
                self::wallet($uid,(int)$tx['amount'],'refund',(string)$id);
            }
            DB::update('transactions',['status'=>'refunded'],'id=?',[$id]);
            DB::commit();
        } catch (\Throwable $e) { DB::rollback(); throw $e; }
    }
    /** Only after staff independently reconciles an unpaid request in the provider portal. */
    public static function cancelSubscription(int $id): void
    {
        $uid=(int)DB::val('SELECT user_id FROM subscriptions WHERE id=?',[$id]);
        DB::begin();
        try {
            self::userLock($uid);
            $s=DB::row('SELECT * FROM subscriptions WHERE id=? FOR UPDATE',[$id]);
            if (!$s||$s['status']!=='active') throw new \DomainException(\App\Bot\I18n::get('ui506'));
            if (DB::val("SELECT 1 FROM subscriptions WHERE user_id=? AND plan_id=? AND id>? AND status='active' AND ends_at>NOW() LIMIT 1",[$uid,$s['plan_id'],$id])) throw new \DomainException(\App\Bot\I18n::get('ui507'));
            DB::update('subscriptions',['status'=>'cancelled'],'id=?',[$id]); DB::commit();
        } catch (\Throwable $e) {DB::rollback();throw $e;}
    }
    public static function cancelPending(int $id): void
    {
        $uid=(int)DB::val('SELECT user_id FROM transactions WHERE id=?',[$id]);
        DB::begin();
        try {
            self::userLock($uid);
            $tx=DB::row('SELECT * FROM transactions WHERE id=? FOR UPDATE',[$id]);
            if (!$tx||$tx['status']!=='pending') throw new \DomainException(\App\Bot\I18n::get('ui508'));
            DB::update('transactions',['status'=>'failed'],'id=?',[$id]);
            if ($tx['coupon_id']) DB::exec('UPDATE coupons SET used_count=GREATEST(0,used_count-1) WHERE id=?',[$tx['coupon_id']]);
            DB::commit();
        } catch (\Throwable $e) { DB::rollback();throw $e;}
    }
    public static function expire(bool $notify=true): string
    {
        $n=DB::exec("UPDATE subscriptions SET status='expired' WHERE status='active' AND ends_at<=NOW()");
        $sent=0;
        if ($notify && Settings::get('bot_token')) {
            $tg=Telegram::fromSettings();
            foreach (DB::all("SELECT s.id,s.ends_at,u.language_code,u.telegram_id,u.id uid,p.title FROM subscriptions s JOIN users u ON u.id=s.user_id JOIN plans p ON p.id=s.plan_id WHERE s.status='active' AND s.reminded=0 AND s.ends_at>NOW() AND s.ends_at<=NOW()+INTERVAL 3 DAY AND u.bot_blocked=0 AND u.is_banned=0 AND NOT EXISTS (SELECT 1 FROM subscriptions n WHERE n.user_id=s.user_id AND n.plan_id=s.plan_id AND n.status='active' AND (n.ends_at>s.ends_at OR (n.ends_at=s.ends_at AND n.id>s.id))) LIMIT 100") as $r) {
                if (!DB::exec('UPDATE subscriptions SET reminded=1 WHERE id=? AND reminded=0',[$r['id']])) continue;
                $response=$tg->send((int)$r['telegram_id'],\App\Bot\I18n::t($r,'ui509').Fmt::esc($r['title']).\App\Bot\I18n::t($r,'ui510').Fmt::esc($r['ends_at']).\App\Bot\I18n::t($r,'ui511'), ['inline_keyboard'=>[[['text'=>\App\Bot\I18n::t($r,'ui512'),'callback_data'=>'sh:home']]]]);
                if ($response['ok']??false) $sent++;
                elseif (preg_match('/blocked|deactivated|chat not found/i',(string)($response['description']??''))) DB::update('users',['bot_blocked'=>1],'id=?',[$r['uid']]);
                else DB::update('subscriptions',['reminded'=>0],'id=?',[$r['id']]);
                usleep(50000);
            }
        }
        return "expired=$n reminded=$sent";
    }
}
