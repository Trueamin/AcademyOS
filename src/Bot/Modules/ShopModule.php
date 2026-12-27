<?php
declare(strict_types=1);
namespace App\Bot\Modules;

use App\Bot\{Ctx,Kb,Module,I18n};
use App\Core\DB;
use App\Services\{Shop,Fmt};
use App\Services\Payment\ZarinpalGateway;

final class ShopModule extends Module
{
    public static function prefix(): string {return 'sh';}
    public function commands(): array {return ['shop'=>\App\Bot\I18n::get('ui397'),'language'=>\App\Bot\I18n::get('ui398')];}
    public function states(): array {return ['shop_amount','shop_coupon','shop_order'];}
    private function t(Ctx $c,string $k,mixed ...$a): string {return I18n::t($c->user,$k,...$a);}
    private function btn(Ctx $c,string $k,string $cb): array {return Kb::btn($this->t($c,$k),$cb);}
    private function back(Ctx $c): array {return [$this->btn($c,'back','sh:home'),$this->btn($c,'home','m:home')];}
    public function menuRows(Ctx $c): array {return [[85,[$this->btn($c,'shop','sh:home')]]];}
    public function onCommand(Ctx $c,string $cmd,string $arg): bool
    {
        if ($cmd==='shop') {$this->home($c);return true;}
        if ($cmd==='language') {$c->show($this->t($c,'language'),Kb::rows([[Kb::btn(\App\Bot\I18n::get('ui399'),'sh:lang:fa'),Kb::btn('English','sh:lang:en')],$this->back($c)]));return true;}
        return false;
    }
    private function home(Ctx $c): void
    {
        $c->clearState(); $c->refreshUser();
        $c->show('<b>'.$this->t($c,'shop').'</b>'."\n".$this->t($c,'balance',number_format((int)$c->user['wallet_balance'])),Kb::rows([
            [$this->btn($c,'plans','sh:list:plan:1'),$this->btn($c,'paths','sh:list:path:1')],
            [$this->btn($c,'topup','sh:top'),$this->btn($c,'history','sh:hist:1')],
            [$this->btn($c,'home','m:home')],
        ]));
    }
    private function listing(Ctx $c,string $kind,int $page): void
    {
        $page=max(1,min(1000,$page)); $offset=($page-1)*15;
        if ($kind==='plan') $rows=DB::all("SELECT id,title,price,duration_days FROM plans WHERE is_active=1 AND price>0 ORDER BY sort,id LIMIT 16 OFFSET $offset");
        elseif ($kind==='path') $rows=DB::all("SELECT id,title,price FROM paths WHERE status='published' AND is_free=0 AND price>0 AND EXISTS (SELECT 1 FROM chapters c JOIN lessons l ON l.chapter_id=c.id WHERE c.path_id=paths.id AND c.status='published' AND l.status='published') ORDER BY sort,id LIMIT 16 OFFSET $offset");
        else return;
        $kb=[];
        foreach (array_slice($rows,0,15) as $r) $kb[]=[Kb::btn(str_cut($r['title'],30).' · '.number_format((int)$r['price']).' T'.(isset($r['duration_days'])?' · '.$r['duration_days'].'d':''),"sh:item:$kind:".$r['id'])];
        $nav=[];
        if ($page>1) $nav[]=Kb::btn('‹',"sh:list:$kind:".($page-1));
        if (count($rows)>15) $nav[]=Kb::btn('›',"sh:list:$kind:".($page+1));
        $kb[]=$nav; $kb[]=$this->back($c);
        $c->show($this->t($c,$kind==='plan'?'plans':'paths').(!$rows?"\n".$this->t($c,'empty'):''),Kb::rows($kb));
    }
    private function order(Ctx $c,string $kind,int $id,string $coupon=''): void
    {
        $q=Shop::quote($kind,$id,$coupon);
        $key=bin2hex(random_bytes(16));
        $c->setState('shop_order',['kind'=>$kind,'id'=>$id,'coupon'=>$coupon,'key'=>$key,'amount'=>$q['amount']]);
        $t='<b>'.Fmt::esc($q['title']).'</b>'."\n".$this->t($c,'price',number_format($q['amount']))."\n".$this->t($c,'discount',number_format($q['discount']));
        if ($kind==='plan') {
            $p=DB::row('SELECT * FROM plans WHERE id=?',[$id]);
            $t.="\n".$this->t($c,'days',$p['duration_days'])."\nAI: ".$p['ai_daily_limit']." / day\n".Fmt::esc($p['description']);
        }
        $rows=[];
        if ($kind!=='wallet_topup') $rows[]=[$this->btn($c,'coupon','sh:coupon:'.$key),$this->btn($c,'wallet','sh:pay:wallet:'.$key)];
        if (ZarinpalGateway::configured() && $q['amount']>0) $rows[]=[$this->btn($c,'gateway','sh:pay:zarinpal:'.$key)];
        elseif ($q['amount']>0) $t.="\n".$this->t($c,'unconfigured');
        $rows[]=$this->back($c); $c->show($t,Kb::rows($rows));
    }
    private function receipt(Ctx $c,array $tx): void
    {
        $rows=[];
        $t=$this->t($c,$tx['status']==='paid'?'paid':($tx['status']==='pending'?'pending':'stale'),$tx['id']);
        if ($tx['status']==='pending' && $tx['authority']) {
            $rows[]=[Kb::url($this->t($c,'pay'),Shop::gateway()->paymentUrl($tx['authority'])), $this->btn($c,'check','sh:check:'.$tx['id'])];
        }
        $rows[]=$this->back($c); $c->show($t,Kb::rows($rows));
    }
    private function history(Ctx $c,int $page): void
    {
        $page=max(1,min(1000,$page)); $offset=($page-1)*10;
        $rows=DB::all("SELECT * FROM transactions WHERE user_id=? ORDER BY id DESC LIMIT 11 OFFSET $offset",[$c->uid()]);
        $t='<b>'.$this->t($c,'history')."</b>\n";
        $kb=[];
        foreach (array_slice($rows,0,10) as $r) {
            $meta=json_dec($r['meta']); $t.="\n#".$r['id'].' '.Fmt::esc(str_cut($meta['title']??$r['kind'],35)).' — '.number_format((int)$r['amount']).' T — '.Fmt::esc($r['status']);
            if ($r['status']==='pending' && $r['authority']) $kb[]=[Kb::btn('#'.$r['id'].' · '.$this->t($c,'check'),'sh:check:'.$r['id']),Kb::url($this->t($c,'pay'),Shop::gateway()->paymentUrl($r['authority']))];
        }
        $t.="\n\n".$this->t($c,'plans').":\n";
        foreach (DB::all("SELECT p.title,s.ends_at,s.status FROM subscriptions s JOIN plans p ON p.id=s.plan_id WHERE s.user_id=? ORDER BY s.ends_at DESC LIMIT 5",[$c->uid()]) as $s) $t.=Fmt::esc(str_cut($s['title'],35)).' · '.$s['ends_at'].' · '.$s['status']."\n";
        $nav=[];
        if ($page>1) $nav[]=Kb::btn('‹','sh:hist:'.($page-1));
        if (count($rows)>10) $nav[]=Kb::btn('›','sh:hist:'.($page+1));
        $kb[]=$nav; $kb[]=$this->back($c);
        $c->show($t,Kb::rows($kb));
    }
    public function callback(Ctx $c,string $action,array $args): void
    {
        try {
            [$state,$d]=$c->state();
            switch($action) {
                case 'home': $this->home($c); break;
                case 'language': $this->onCommand($c,'language','');break;
                case 'lang':
                    if (in_array($args[0]??'', ['fa','en'],true)) { DB::update('users',['language_code'=>$args[0]],'id=?',[$c->uid()]); $c->refreshUser(); I18n::select($c->user); $c->reply($this->t($c,'language_set')); (new StartModule())->onCommand($c,'start',''); }
                    break;
                case 'list': $c->clearState(); $this->listing($c,$args[0]??'',(int)($args[1]??1)); break;
                case 'item': $this->order($c,$args[0]??'',(int)($args[1]??0)); break;
                case 'top':
                    if (!ZarinpalGateway::configured()) { $c->show($this->t($c,'unconfigured'),Kb::rows([$this->back($c)])); break;}
                    $c->setState('shop_amount'); $c->show($this->t($c,'topup_prompt'),Kb::rows([$this->back($c)])); break;
                case 'coupon':
                    if ($state!=='shop_order' || ($d['key']??null)!==($args[0]??null)) throw new \DomainException($this->t($c,'stale'));
                    $c->setState('shop_coupon',$d); $c->show($this->t($c,'coupon_prompt'),Kb::rows([$this->back($c)])); break;
                case 'pay':
                    $key=$args[1]??'';
                    $old=DB::row('SELECT * FROM transactions WHERE user_id=? AND order_key=?',[$c->uid(),$key]);
                    if ($old) {$this->receipt($c,$old);break;}
                    if ($state!=='shop_order'||($d['key']??null)!==$key) throw new \DomainException($this->t($c,'stale'));
                    $tx=Shop::purchase($c->uid(),$d['kind'],(int)$d['id'],$d['coupon'],$args[0]??'',$key,null,(int)$d['amount']);
                    $c->clearState(); $this->receipt($c,$tx); break;
                case 'check':
                    $tx=DB::row('SELECT * FROM transactions WHERE user_id=? AND id=?',[$c->uid(),(int)($args[0]??0)]);
                    if (!$tx) throw new \DomainException($this->t($c,'stale'));
                    if ($tx['status']==='pending' && $tx['authority']) $tx=Shop::verify($tx['authority']);
                    $this->receipt($c,$tx); break;
                case 'hist': $c->clearState(); $this->history($c,(int)($args[0]??1)); break;
            }
        } catch (\DomainException $e) { $c->reply(Fmt::esc($e->getMessage()),Kb::rows([$this->back($c)])); }
    }
    public function onText(Ctx $c,string $state,array $d): bool
    {
        try {
            if ($state==='shop_amount') {
                $n=en_num(trim($c->text));
                if (!ctype_digit($n)||strlen($n)>9|| (int)$n<1000 || (int)$n>100000000) throw new \DomainException($this->t($c,'invalid_amount'));
                $this->order($c,'wallet_topup',(int)$n);
            } elseif ($state==='shop_coupon') {
                if (!preg_match('/^[A-Za-z0-9_-]{1,40}$/',trim($c->text))) throw new \DomainException(\App\Bot\I18n::get('ui400'));
                $this->order($c,$d['kind'],(int)$d['id'],trim($c->text));
            } else $c->reply($this->t($c,'stale'),Kb::rows([$this->back($c)]));
        } catch (\DomainException $e) { $c->reply(Fmt::esc($e->getMessage()),Kb::rows([$this->back($c)])); }
        return true;
    }
}
