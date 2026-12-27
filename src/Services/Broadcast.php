<?php
declare(strict_types=1);
namespace App\Services;

use App\Bot\Telegram;
use App\Core\{DB,Settings,Security};

final class Broadcast
{
    public static function enqueue(int $admin,string $text,string $audience): int
    {
        $text=Security::cleanText($text,3000);
        if ($text==='' || !in_array($audience,['all','active7','subscribers'],true)) throw new \DomainException('پیام یا مخاطبان نامعتبر.');
        $filter=match($audience) {
            'active7'=>"AND last_seen_at >= NOW()-INTERVAL 7 DAY",
            'subscribers'=>"AND EXISTS (SELECT 1 FROM subscriptions s WHERE s.user_id=users.id AND s.status='active' AND s.ends_at>NOW())",
            default=>'',
        };
        DB::begin();
        try {
            $id=DB::insert('broadcasts',['admin_id'=>$admin,'message'=>$text,'audience'=>$audience]);
            DB::exec("INSERT INTO broadcast_queue (broadcast_id,user_id) SELECT ?,id FROM users WHERE bot_blocked=0 AND is_banned=0 $filter",[$id]);
            DB::commit(); return $id;
        } catch (\Throwable $e) {DB::rollback();throw $e;}
    }
    public static function run(int $limit=200): string
    {
        if (!Settings::get('bot_token')) return 'skipped (bot not configured)';
        if ((int)DB::val("SELECT GET_LOCK('academy_broadcast_worker',0)")!==1) return 'worker already running';
        $sent=0;$failed=0;$skipped=0;
        try {
            // Ambiguous sends after process termination are not retried automatically: avoid duplicate broadcasts.
            DB::exec("UPDATE broadcast_queue SET status='failed',error='interrupted delivery; check manually' WHERE status='sending'");
            if (Settings::int('broadcast_retry_after')>time()) return 'Telegram retry_after window';
            $tg=Telegram::fromSettings();
            $limit=max(1,min(500,$limit)); $deadline=microtime(true)+45;
            foreach (DB::all("SELECT q.*,b.message,u.telegram_id,u.bot_blocked,u.is_banned FROM broadcast_queue q JOIN broadcasts b ON b.id=q.broadcast_id LEFT JOIN users u ON u.id=q.user_id WHERE q.status='pending' AND (q.next_attempt IS NULL OR q.next_attempt<=NOW()) ORDER BY q.broadcast_id,q.user_id LIMIT $limit") as $r) {
                if (microtime(true)>$deadline) break;
                $ids=[$r['broadcast_id'],$r['user_id']];
                if (!$r['telegram_id']||$r['bot_blocked']||$r['is_banned']) { DB::update('broadcast_queue',['status'=>'skipped'],'broadcast_id=? AND user_id=?',$ids); $skipped++;continue;}
                DB::exec("UPDATE broadcast_queue SET status='sending',attempts=attempts+1 WHERE broadcast_id=? AND user_id=?",$ids);
                $res=$tg->send((int)$r['telegram_id'],Fmt::esc($r['message']));
                if ($res['ok']??false) {DB::update('broadcast_queue',['status'=>'sent','error'=>null],'broadcast_id=? AND user_id=?',$ids);$sent++;}
                else {
                    $err=mb_substr((string)($res['description']??'unknown response'),0,240);
                    if (preg_match('/blocked|deactivated|chat not found/i',$err)) {DB::update('users',['bot_blocked'=>1],'id=?',[$r['user_id']]);DB::update('broadcast_queue',['status'=>'skipped','error'=>$err],'broadcast_id=? AND user_id=?',$ids);$skipped++;}
                    elseif ((int)($res['error_code']??0)===429 && (int)$r['attempts']<4) {
                        $delay=max(1,min(86400,(int)($res['parameters']['retry_after']??60)));
                        Settings::set('broadcast_retry_after',(string)(time()+$delay));
                        DB::update('broadcast_queue',['status'=>'pending','next_attempt'=>date('Y-m-d H:i:s',time()+$delay),'error'=>$err],'broadcast_id=? AND user_id=?',$ids);
                        break; // entire sender respects retry_after, cron will resume
                    } else {DB::update('broadcast_queue',['status'=>'failed','error'=>$err],'broadcast_id=? AND user_id=?',$ids);$failed++;}
                }
                usleep(50000); // ≤20 attempts/s, including failures.
            }
            return "sent=$sent failed=$failed skipped=$skipped";
        } finally {DB::val("SELECT RELEASE_LOCK('academy_broadcast_worker')");}
    }
}
