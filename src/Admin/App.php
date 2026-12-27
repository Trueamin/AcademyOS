<?php
declare(strict_types=1);

namespace App\Admin;

use App\Core\Config;
use App\Core\DB;
use App\Core\Log;
use App\Core\Security;

/**
 * Admin panel front controller: session, auth, RBAC, CSRF, routing and view rendering.
 * URLs are relative (index.php?p=page&a=action) so the panel works from any sub-folder.
 */
final class App
{
    public static array $admin = [];

    /** page => roles allowed */
    private const ACCESS = [
        'dashboard' => ['owner', 'admin', 'editor', 'support'],
        'users' => ['owner', 'admin', 'support'],
        'settings' => ['owner', 'admin'],
        'logs' => ['owner', 'admin'],
        'api' => ['owner', 'admin', 'editor', 'support'],
        'crud' => ['owner', 'admin', 'editor'],
    ];

    public static function run(): void
    {
        if (!Config::installed()) {
            header('Location: ../install/');
            exit;
        }
        self::startSession();
        self::headers();
        foreach ($_GET as $value) if (!is_string($value)) {http_response_code(400);exit('Invalid query');}

        $p = preg_replace('/[^a-z_]/', '', (string) ($_GET['p'] ?? 'dashboard')) ?: 'dashboard';
        $a = preg_replace('/[^a-z_]/', '', (string) ($_GET['a'] ?? 'index')) ?: 'index';

        if ($p === 'login') {
            Pages::login();
            return;
        }
        if (empty($_SESSION['admin_id'])) {
            self::redirect(self::url('login'));
        }
        $row = DB::row('SELECT * FROM admins WHERE id = ? AND is_active = 1', [(int) $_SESSION['admin_id']]);
        if (!$row || !SessionAuth::valid((int)$_SESSION['admin_id'])) {
            SessionAuth::logout();
            self::redirect(self::url('login'));
        }
        self::$admin = $row;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $token = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
            if (!Security::csrfValid(is_string($token) ? $token : null)) {
                http_response_code(419);
                exit('CSRF token mismatch — reload the page.');
            }
        }

        if ($p === 'logout') {
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                SessionAuth::logout();
                self::redirect(self::url('login'));
            }
            self::redirect(self::url('dashboard'));
        }

        $resources = Resources::all();
        $extra = self::extraPages();
        $area = isset($resources[$p]) ? 'crud' : $p;
        if (isset($extra[$p])) {
            if (!in_array($row['role'], $extra[$p][0], true)) {
                http_response_code(403);
                self::view('error', ['title' => '403', 'msg' => 'دسترسی نقش «' . $row['role'] . '» به این بخش مجاز نیست.']);
                return;
            }
            call_user_func($extra[$p][3], $a);
            return;
        }
        if (!isset(self::ACCESS[$area])) {
            http_response_code(404);
            self::view('error', ['title' => '404', 'msg' => 'صفحه پیدا نشد: ' . $p]);
            return;
        }
        if (!in_array($row['role'], self::ACCESS[$area], true)) {
            http_response_code(403);
            self::view('error', ['title' => '403', 'msg' => 'دسترسی نقش «' . $row['role'] . '» به این بخش مجاز نیست.']);
            return;
        }

        match (true) {
            $p === 'dashboard' => Pages::dashboard(),
            $p === 'users' => Pages::users($a),
            $p === 'settings' => Pages::settings($a),
            $p === 'logs' => Pages::logs($a),
            $p === 'api' => Pages::api($a),
            default => (new Crud($p, $resources[$p]))->handle($a),
        };
    }

    /** Custom pages registered by later parts in config/admin_pages.php: page => [roles, label, icon, handler]. */
    public static function extraPages(): array
    {
        return is_file(APP_ROOT . '/config/admin_pages.php') ? (array) require APP_ROOT . '/config/admin_pages.php' : [];
    }

    private static function startSession(): void
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || str_starts_with((string)Config::get('base_url',''),'https://');
        session_name('acad_admin');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies','1');
        session_start();
        // idle timeout: 2 hours
        if (!empty($_SESSION['last']) && time() - $_SESSION['last'] > 7200) {
            session_unset();
            session_regenerate_id(true);
        }
        $_SESSION['last'] = time();
    }

    private static function headers(): void
    {
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline'; script-src 'self'; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('Cache-Control: no-store');
        if (str_starts_with((string)Config::get('base_url',''),'https://')) header('Strict-Transport-Security: max-age=31536000');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    }

    /* ---------------- helpers used by controllers & views ---------------- */

    public static function url(string $page, array $params = []): string
    {
        $q = ['p' => $page] + $params;
        return 'index.php?' . http_build_query($q);
    }

    public static function redirect(string $url): never
    {
        header('Location: ' . $url);
        exit;
    }

    public static function flash(string $type, string $msg): void
    {
        $_SESSION['flash'][] = [$type, $msg];
    }

    public static function role(): string
    {
        return (string) (self::$admin['role'] ?? '');
    }

    public static function canWrite(): bool
    {
        return in_array(self::role(), ['owner', 'admin', 'editor'], true);
    }

    public static function isAdmin(): bool
    {
        return in_array(self::role(), ['owner', 'admin'], true);
    }

    public static function audit(string $action, string $entity, string|int|null $id = null, ?string $details = null): void
    {
        Log::audit((int) (self::$admin['id'] ?? 0) ?: null, $action, $entity, $id, $details);
    }

    /** Render a view inside the layout. */
    public static function view(string $tpl, array $vars = [], bool $layout = true): void
    {
        extract($vars, EXTR_SKIP);
        ob_start();
        require __DIR__ . '/views/' . $tpl . '.php';
        $content = ob_get_clean();
        if (!$layout) {
            echo $content;
            return;
        }
        $title ??= 'پنل مدیریت';
        $page = $page ?? ($_GET['p'] ?? 'dashboard');
        require __DIR__ . '/views/layout.php';
    }

    public static function json(array $data, int $code = 200): never
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function post(string $key, string $default = ''): string
    {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : $default;
    }
}
