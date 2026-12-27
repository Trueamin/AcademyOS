<?php
declare(strict_types=1);

namespace App\Bot;

use App\Core\Config;
use App\Core\DB;
use App\Core\Log;
use App\Core\Security;
use App\Core\Settings;

/** Receives a Telegram update, resolves the user and dispatches to the right module. */
final class Kernel
{
    /** @var array<string, Module> prefix => module */
    private static array $modules = [];

    public function __construct(private Telegram $tg)
    {
        if (!self::$modules) {
            foreach ((array) require APP_ROOT . '/config/modules.php' as $class) {
                /** @var Module $m */
                $m = new $class();
                self::$modules[$class::prefix()] = $m;
            }
        }
    }

    /** @return array<string, Module> */
    public static function modules(): array
    {
        return self::$modules;
    }

    public function handle(array $u): void
    {
        $uid = (int) ($u['update_id'] ?? 0);
        if ($uid > 0 && DB::exec('INSERT IGNORE INTO processed_updates (update_id) VALUES (?)', [$uid]) === 0) {
            return; // duplicate delivery
        }

        if (isset($u['my_chat_member'])) {
            $this->onMyChatMember($u['my_chat_member']);
            return;
        }

        $cb = $u['callback_query'] ?? null;
        $msg = $cb['message'] ?? $u['message'] ?? null;
        $from = $cb['from'] ?? $u['message']['from'] ?? null;
        if (!$msg || !$from || ($msg['chat']['type'] ?? '') !== 'private' || !empty($from['is_bot'])) {
            if ($cb) {
                $this->tg->answer((string) $cb['id']);
            }
            return;
        }

        I18n::select($from);
        $user = $this->upsertUser($from);
        I18n::select($user);
        $ctx = new Ctx(
            $this->tg, $u, $user, (int) $msg['chat']['id'], $cb ? (int) $msg['message_id'] : null,
            trim((string) ($u['message']['text'] ?? '')), $cb ? (string) $cb['id'] : null
        );

        try {
            if (!Security::rateLimit('bot:' . $user['id'], 45, 60)) {
                $ctx->toast(\App\Bot\I18n::get('ui420'));
                return;
            }
            if ((int) $user['is_banned'] === 1) {
                $ctx->toast();
                $ctx->reply(\App\Bot\I18n::get('ui421') . ($user['ban_reason'] ? \App\Bot\I18n::get('ui422') . \App\Services\Fmt::esc($user['ban_reason']) : ''));
                return;
            }
            if (Settings::bool('maintenance')) {
                $ctx->toast();
                $ctx->reply(\App\Bot\I18n::get('ui423'));
                return;
            }
            DB::insert('user_activity', ['user_id'=>$user['id'],'day'=>date('Y-m-d')], true);
            if (!Settings::get('activity_since')) { Settings::set('activity_since', date('Y-m-d')); }
            $cb ? $this->onCallback($ctx, (string) $cb['data']) : $this->onMessage($ctx);
        } catch (\Throwable $e) {
            Log::error('Handler failed: ' . $e->getMessage(), ['file' => $e->getFile() . ':' . $e->getLine(), 'update' => $u]);
            $ctx->toast();
            $ctx->reply(\App\Bot\I18n::get('ui424'));
        } finally {
            if ($cb && !$ctx->answered) {
                $this->tg->answer((string) $cb['id']);
            }
        }
    }

    private function onCallback(Ctx $c, string $data): void
    {
        if ($data === 'noop') {
            return;
        }
        $parts = explode(':', $data);
        $prefix = array_shift($parts);
        $action = array_shift($parts) ?? '';

        // onboarding gate
        if ($c->user['onboarding_step'] !== 'done' && !in_array($prefix, ['s', 'pl'], true) && !($prefix==='sh' && $action==='lang')) {
            self::$modules['s']->callback($c, 'resume', []);
            return;
        }
        if (!isset(self::$modules[$prefix])) {
            $c->toast(\App\Bot\I18n::get('ui425'));
            return;
        }
        self::$modules[$prefix]->callback($c, $action, $parts);
    }

    private function onMessage(Ctx $c): void
    {
        $text = $c->text;

        if ($text !== '' && $text[0] === '/') {
            [$cmd, $arg] = array_pad(preg_split('/\s+/', $text, 2) ?: [], 2, '');
            $cmd = strtolower(explode('@', ltrim($cmd, '/'))[0]);
            if (!in_array($cmd,['start','language'],true) && $c->user['onboarding_step'] !== 'done') {
                self::$modules['s']->callback($c, 'resume', []);
                return;
            }
            if ($cmd === 'cancel') {
                $c->clearState();
                self::$modules['m']->callback($c, 'home', []);
                return;
            }
            $c->clearState();
            foreach (self::$modules as $m) {
                if ($m->onCommand($c, $cmd, trim($arg))) {
                    return;
                }
            }
            self::$modules['m']->callback($c, 'home', []);
            return;
        }

        if ($c->user['onboarding_step'] !== 'done') {
            self::$modules['s']->callback($c, 'resume', []);
            return;
        }

        [$state, $data] = $c->state();
        if ($state !== '') {
            foreach (self::$modules as $m) {
                if (in_array($state, $m->states(), true) && $m->onText($c, $state, $data)) {
                    return;
                }
            }
            $c->clearState();
        }

        foreach (self::$modules as $m) {
            if ($m->onFreeText($c)) {
                return;
            }
        }
        $c->reply(\App\Bot\I18n::get('ui426'), Kb::rows([[Kb::home()]]));
    }

    private function onMyChatMember(array $m): void
    {
        if (($m['chat']['type'] ?? '') !== 'private') {
            return;
        }
        $blocked = in_array($m['new_chat_member']['status'] ?? '', ['kicked', 'left'], true) ? 1 : 0;
        DB::update('users', ['bot_blocked' => $blocked], 'telegram_id = ?', [(int) $m['chat']['id']]);
    }

    private function upsertUser(array $from): array
    {
        $tid = (int) $from['id'];
        $first = Security::cleanText((string) ($from['first_name'] ?? ''), 100);
        $last = Security::cleanText((string) ($from['last_name'] ?? ''), 100);
        $uname = isset($from['username']) ? Security::cleanText((string) $from['username'], 60) : null;
        $display = trim("$first $last") ?: ($uname ?: \App\Bot\I18n::get('ui427'));
        $user = DB::row('SELECT * FROM users WHERE telegram_id = ?', [$tid]);
        if (!$user) {
            DB::insert('users', [
                'telegram_id' => $tid, 'username' => $uname, 'first_name' => $first, 'last_name' => $last,
                'display_name' => mb_substr($display,0,120), 'language_code' => substr((string) ($from['language_code'] ?? 'fa'), 0, 10),
                'last_seen_at' => now(),
            ], true);
            return DB::row('SELECT * FROM users WHERE telegram_id = ?', [$tid]);
        }
        DB::update('users', [
            'username' => $uname, 'first_name' => $first, 'last_name' => $last, 'display_name' => mb_substr($display,0,120),
            'bot_blocked' => 0, 'last_seen_at' => now(),
        ], 'id = ?', [$user['id']]);
        $user['display_name'] = $display;
        $user['bot_blocked'] = 0;
        return $user;
    }

    /** All commands from all modules, for setMyCommands. */
    public static function allCommands(): array
    {
        $out = [];
        foreach (self::$modules as $m) {
            foreach ($m->commands() as $cmd => $desc) {
                $out[] = ['command' => $cmd, 'description' => $desc];
            }
        }
        return $out;
    }
}
