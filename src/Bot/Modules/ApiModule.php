<?php
declare(strict_types=1);
namespace App\Bot\Modules;
use App\Bot\{Ctx,I18n,Kb,Module};
use App\Core\DB;

final class ApiModule extends Module
{
    public static function prefix(): string {return 'ak';}
    public function commands(): array {return ['api'=>I18n::get('api_title')];}
    public function onCommand(Ctx $c,string $cmd,string $arg): bool
    {
        if ($cmd!=='api') return false;
        $this->callback($c,'list',[]);
        return true;
    }
    public function callback(Ctx $c,string $action,array $args): void
    {
        $uid=$c->uid();
        $arg=$args[0]??'';
        $scopes=['me','progress','both'];
        $text=I18n::get('api_intro');
        if ($action==='drop') DB::exec('DELETE FROM api_tokens WHERE user_id=? AND id=?',[$uid,(int)$arg]);
        if ($action==='new' && in_array($arg,$scopes,true)) {
            DB::begin();
            try {
                DB::val('SELECT id FROM users WHERE id=? FOR UPDATE',[$uid]);
                DB::exec('DELETE FROM api_tokens WHERE user_id=? AND expires_at<=NOW()',[$uid]);
                if (DB::val('SELECT COUNT(*) FROM api_tokens WHERE user_id=?',[$uid])<5) {
                    $token='aca_'.bin2hex(random_bytes(32));
                    $digest=hash('sha256',$token);
                    DB::exec('INSERT INTO api_tokens(user_id,digest,scope,expires_at) VALUES(?,?,?,DATE_ADD(NOW(),INTERVAL 30 DAY))',[$uid,$digest,$arg]);
                } else $text=I18n::get('api_limit');
                DB::commit();
            } finally {DB::rollback();}
            if (isset($token)) {
                $res=$c->tg->send($c->chatId,I18n::get('api_saved')."\n<code>$token</code>",null,['protect_content'=>true]);
                if (empty($res['ok'])) {
                    DB::exec('DELETE FROM api_tokens WHERE digest=?',[$digest]);
                    $text=I18n::get('ui424');
                }
            }
        }
        $rows=[array_map(fn($s)=>Kb::btn(I18n::get('api_'.$s),'ak:new:'.$s),$scopes)];
        foreach (DB::all('SELECT id,scope,expires_at FROM api_tokens WHERE user_id=? AND expires_at>NOW() ORDER BY id DESC',[$uid]) as $r) {
            $rows[]=[Kb::btn(I18n::get('api_revoke').' #'.$r['id'].' '.I18n::get('api_'.$r['scope']).' '.$r['expires_at'],'ak:drop:'.$r['id'])];
        }
        $rows[]=[Kb::home()];
        $c->show($text,Kb::rows($rows));
    }
}
