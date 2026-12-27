<?php
declare(strict_types=1);
use App\Core\{Settings, Security, DB};
use App\Services\{Gamify, Mastery, CareerInterview};
use App\Bot\{Telegram, Kb};

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function telegramId(string $raw): int
{
    $token = (string)Settings::get('bot_token', '');
    if ($token === '' || $raw === '' || strlen($raw)>12288) return 0;
    $fields = [];
    foreach (explode('&', $raw) as $pair) {
        $kv = explode('=', $pair, 2);
        if (count($kv)!==2 || !preg_match('/^[a-zA-Z0-9_]+$/D',$kv[0]) || isset($fields[$kv[0]])) return 0;
        $fields[$kv[0]] = urldecode($kv[1]);
    }
    $hash = $fields['hash'] ?? '';
    unset($fields['hash']);
    ksort($fields, SORT_STRING);
    $lines = [];
    foreach ($fields as $k=>$v) $lines[] = $k.'='.$v;
    $key = hash_hmac('sha256', $token, 'WebAppData', true);
    if (!hash_equals(hash_hmac('sha256', implode("\n", $lines), $key), $hash)) return 0;
    $age = time() - (int)($fields['auth_date'] ?? 0);
    if ($age < -60 || $age > 1800) return 0;
    $user = json_decode($fields['user'] ?? '', true);
    return (int)($user['id'] ?? 0);
}
try {
    require dirname(__DIR__,2).'/src/bootstrap.php';
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(405,['error'=>'method']);
    if (Settings::bool('maintenance')) respond(503,['error'=>'maintenance']);
    if (!Security::rateLimit('career-ip:'.($_SERVER['REMOTE_ADDR']??''),180,60)) respond(429,['error'=>'limit']);
    $body = json_decode((string)file_get_contents('php://input',false,null,0,16384),true);
    if (!is_string($body['init']??null) || !($tid=telegramId($body['init']))) respond(401,['error'=>'auth']);
    $uid = (int) DB::val('SELECT id FROM users WHERE telegram_id=? AND is_banned=0 AND onboarding_step=\'done\'',[$tid]);
    if (!$uid) respond(403,['error'=>'account']);
    if (!Security::rateLimit('career:'.$uid,40,60)) respond(429,['error'=>'limit']);
    $feedback = null;
    switch ($body['action'] ?? '') {
        case 'open':
            $targets = ['lesson'=>['ادامهٔ یادگیری','pa:cont'],'practice'=>['تمرین عملی','pc:l:1'],
                'challenge'=>['چالش‌ها','ch:home'],'project'=>['پروژه‌ها','pj:l:1'],'review'=>['مرور درس‌ها','rv:home']];
            $target = $targets[$body['target']??''] ?? null;
            if (!$target) respond(400,['error'=>'target']);
            if (!Security::rateLimit('career-send:'.$uid,5,60)) respond(429,['error'=>'limit']);
            $sent = Telegram::fromSettings()->send($tid,'🚀 مسیر شغلی · '.$target[0],Kb::rows([[Kb::btn(...$target)],[Kb::home()]]));
            if (empty($sent['ok'])) respond(502,['error'=>'send']);
            respond(200,['sent'=>true]);
        case 'answer':
            if (!is_int($body['id']??null) || !is_int($body['choice']??null)) respond(400,['error'=>'answer']);
            $feedback=CareerInterview::grade($uid,$body['id'],$body['choice']);
            break;
        case 'load': break;
        default: respond(400,['error'=>'action']);
    }
    $u=DB::row('SELECT display_name,xp,streak_current,last_active_date FROM users WHERE id=?',[$uid]);
    $days=[];
    foreach (DB::all('SELECT DATE(created_at) d, SUM(amount) v FROM xp_log WHERE user_id=? AND created_at>=CURDATE()-INTERVAL 6 DAY GROUP BY DATE(created_at)',[$uid]) as $r) $days[$r['d']]=(int)$r['v'];
    $week=[];
    for ($i=6;$i>=0;$i--) {
        $t=strtotime("-$i days");
        $week[]=[(int)date('w',$t),$days[date('Y-m-d',$t)]??0];
    }
    respond(200,[
        'name'=>$u['display_name'],'xp'=>(int)$u['xp'],'streak'=>Gamify::liveStreak($u),
        'week'=>$week,'skills'=>Mastery::weakest($uid,4),
        'lesson'=>(int)DB::val("SELECT COUNT(*) FROM user_lessons WHERE user_id=? AND status='completed'",[$uid]),
        'practice'=>(int)DB::val('SELECT COUNT(DISTINCT exercise_id) FROM exercise_attempts WHERE user_id=? AND is_correct=1',[$uid]),
        'challenge'=>(int)DB::val('SELECT COUNT(DISTINCT challenge_id) FROM challenge_submissions WHERE user_id=? AND is_correct=1',[$uid]),
        'projects'=>DB::col("SELECT p.title FROM user_projects up JOIN projects p ON p.id=up.project_id WHERE up.user_id=? AND up.status='completed' ORDER BY up.completed_at DESC",[$uid]),
        'questions'=>array_map(fn($q)=>array_slice($q,0,4),CareerInterview::QUESTIONS),
        'done'=>CareerInterview::answered($uid),'feedback'=>$feedback
    ]);
} catch (InvalidArgumentException) {respond(400,['error'=>'invalid']);}
catch (Throwable $e) {error_log('career: '.get_class($e).' '.basename($e->getFile()).':'.$e->getLine());respond(503,['error'=>'unavailable']);}
