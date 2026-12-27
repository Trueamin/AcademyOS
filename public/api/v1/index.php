<?php
declare(strict_types=1);
use App\Core\{DB,Security,Settings};
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function respond(int $status,array $body): never {
    http_response_code($status);
    echo json_encode($body,JSON_UNESCAPED_UNICODE);
    exit;
}
try {
    require dirname(__DIR__,3).'/src/bootstrap.php';
    if ($_SERVER['REQUEST_METHOD']!=='GET') {header('Allow: GET');respond(405,['error'=>'method']);}
    if (Settings::bool('maintenance')) respond(503,['error'=>'maintenance']);
    if (!Security::rateLimit('api-ip:'.($_SERVER['REMOTE_ADDR']??''),120,60)) respond(429,['error'=>'rate_limit']);
    $auth=$_SERVER['HTTP_AUTHORIZATION']??$_SERVER['REDIRECT_HTTP_AUTHORIZATION']??'';
    $row=preg_match('/^Bearer (aca_[0-9a-f]{64})$/D',$auth,$m)
        ? DB::row('SELECT t.id,t.user_id,t.scope FROM api_tokens t JOIN users u ON u.id=t.user_id WHERE t.digest=? AND t.expires_at>NOW() AND u.is_banned=0',[hash('sha256',$m[1])]) : null;
    if (!$row) {header('WWW-Authenticate: Bearer');respond(401,['error'=>'unauthorized']);}
    if (!Security::rateLimit('api-token:'.$row['id'],30,60)) respond(429,['error'=>'rate_limit']);
    $resource=$_GET['resource']??'me';
    if (array_diff(array_keys($_GET),['resource']) || !in_array($resource,['me','progress'],true)) respond(400,['error'=>'resource']);
    if (!in_array($row['scope'],['both',$resource],true)) respond(403,['error'=>'scope']);
    $query=$resource==='me'
        ? 'SELECT display_name,language_code,skill_level FROM users WHERE id=?'
        : "SELECT xp,streak_current,(SELECT COUNT(*) FROM user_lessons WHERE user_id=users.id AND status='completed') AS completed_lessons FROM users WHERE id=?";
    respond(200,['data'=>DB::row($query,[$row['user_id']])]);
} catch (Throwable) {respond(503,['error'=>'unavailable']);}
