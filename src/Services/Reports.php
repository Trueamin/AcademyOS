<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\{DB,Settings};

final class Reports
{
    /** Exact calendar-day retention among users registered on fully observed days.
     * Historical last_seen_at cannot reconstruct earlier activity.
     */
    public static function retention(): array
    {
        $since=(string)Settings::get('activity_since',date('Y-m-d'));
        $out=[];
        foreach ([1,7,30] as $n) {
            // today is incomplete and is never counted as a target day.
            $r=DB::row("SELECT COUNT(*) eligible,COUNT(a.user_id) returned_users FROM users u LEFT JOIN user_activity a ON a.user_id=u.id AND a.day=DATE(u.created_at)+INTERVAL $n DAY WHERE DATE(u.created_at)>=? AND DATE(u.created_at)+INTERVAL $n DAY<CURDATE()",[$since]);
            $eligible=(int)$r['eligible'];$returned=(int)$r['returned_users'];
            $out[]=['day'=>$n,'eligible'=>$eligible,'returned'=>$returned,'rate'=>$eligible?round(100*$returned/$eligible,1):null];
        }
        return $out;
    }
    public static function data(): array
    {
        $stats=DB::row("SELECT COUNT(*) users,COALESCE(AVG(xp),0) avg_xp,AVG(placement_score) avg_placement FROM users");
        foreach ([1=>'dau',7=>'wau',30=>'mau'] as $days=>$key) {
            $d=$days-1;
            $stats[$key]=(int)DB::val("SELECT COUNT(DISTINCT user_id) FROM user_activity WHERE day>=CURDATE()-INTERVAL $d DAY AND day<=CURDATE()");
        }
        $stats['lessons_started']=(int)DB::val('SELECT COUNT(*) FROM user_lessons');
        $stats['lessons_completed']=(int)DB::val("SELECT COUNT(*) FROM user_lessons WHERE status='completed'");
        $stats['paths_started']=(int)DB::val('SELECT COUNT(*) FROM user_paths');
        $stats['paths_completed']=(int)DB::val("SELECT COUNT(*) FROM user_paths WHERE status='completed'");
        $stats['avg_lesson_score']=DB::val("SELECT AVG(best_score) FROM user_lessons WHERE status='completed'");
        $stats['solved_exercises']=(int)DB::val("SELECT COUNT(*) FROM (SELECT user_id,exercise_id FROM exercise_attempts WHERE is_correct=1 GROUP BY user_id,exercise_id) s");
        $stats['completed_projects']=(int)DB::val("SELECT COUNT(*) FROM user_projects WHERE status='completed'");
        $funnel=[
            'ثبت‌نام کاربران'=>(int)$stats['users'],
            'شروع مسیر'=>(int)DB::val('SELECT COUNT(DISTINCT up.user_id) FROM user_paths up JOIN users u ON u.id=up.user_id'),
            'تکمیل حداقل یک درس'=>(int)DB::val("SELECT COUNT(DISTINCT ul.user_id) FROM user_lessons ul JOIN users u ON u.id=ul.user_id WHERE ul.status='completed' AND EXISTS (SELECT 1 FROM user_paths up WHERE up.user_id=ul.user_id)"),
            'تکمیل حداقل یک مسیر'=>(int)DB::val("SELECT COUNT(DISTINCT up.user_id) FROM user_paths up JOIN users u ON u.id=up.user_id WHERE up.status='completed' AND EXISTS (SELECT 1 FROM user_lessons ul WHERE ul.user_id=up.user_id AND ul.status='completed')"),
        ];
        $popular=DB::all("SELECT p.title,COUNT(up.id) enrolled,COALESCE(SUM(up.status='completed'),0) completed FROM paths p LEFT JOIN user_paths up ON up.path_id=p.id GROUP BY p.id,p.title ORDER BY enrolled DESC,p.id LIMIT 30");
        // External receipts include wallet top-ups; internal wallet purchases are not counted again.
        $money=DB::all("SELECT DATE(paid_at) day,SUM(amount) gross FROM transactions WHERE gateway='zarinpal' AND status IN ('paid','refunded') AND paid_at>=CURDATE()-INTERVAL 29 DAY GROUP BY DATE(paid_at) ORDER BY day");
        $ai=DB::all("SELECT day,SUM(requests) requests,SUM(tokens_in) tokens_in,SUM(tokens_out) tokens_out,SUM(cost_usd) cost FROM ai_usage WHERE day>=CURDATE()-INTERVAL 29 DAY GROUP BY day ORDER BY day");
        $cash=[
          'today'=>(int)DB::val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE gateway='zarinpal' AND status IN ('paid','refunded') AND paid_at>=CURDATE()"),
          'month'=>(int)DB::val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE gateway='zarinpal' AND status IN ('paid','refunded') AND paid_at>=DATE_FORMAT(CURDATE(),'%Y-%m-01')"),
          'sales'=>(int)DB::val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE kind IN ('path','plan') AND status='paid' AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta,'$.duplicate_credit')),'false')<>'true' AND paid_at>=DATE_FORMAT(CURDATE(),'%Y-%m-01')"),
          'refunds_total'=>(int)DB::val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE status='refunded'"),
        ];
        return compact('stats','funnel','popular','money','ai','cash')+['retention'=>self::retention(),'since'=>Settings::get('activity_since',date('Y-m-d'))];
    }
}
