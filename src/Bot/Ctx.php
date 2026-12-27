<?php
declare(strict_types=1);

namespace App\Bot;

use App\Core\DB;

/** Per-update context passed to every module. */
final class Ctx
{
    public bool $answered = false;

    public function __construct(
        public readonly Telegram $tg,
        public readonly array $update,
        public array $user,
        public readonly int $chatId,
        public readonly ?int $messageId,
        public readonly string $text,
        public readonly ?string $callbackId,
    ) {
    }

    public function isCallback(): bool
    {
        return $this->callbackId !== null;
    }

    public function uid(): int
    {
        return (int) $this->user['id'];
    }

    /** Send a brand-new message. */
    public function reply(string $text, ?array $kb = null): void
    {
        $this->tg->send($this->chatId, $text, $kb);
    }

    /** Edit the callback's message in place when possible; otherwise send new. */
    public function show(string $text, ?array $kb = null): void
    {
        if ($this->isCallback() && $this->messageId) {
            $res = $this->tg->edit($this->chatId, $this->messageId, $text, $kb);
            if ($res['ok'] ?? false) {
                return;
            }
            if (str_contains((string) ($res['description'] ?? ''), 'not modified')) {
                return;
            }
        }
        $this->tg->send($this->chatId, $text, $kb);
    }

    public function toast(string $text = '', bool $alert = false): void
    {
        if ($this->callbackId !== null) {
            $this->tg->answer($this->callbackId, $text, $alert);
            $this->answered = true;
        }
    }

    /* ---------------- conversation state ---------------- */

    public function state(): array
    {
        $r = DB::row('SELECT state, data FROM user_states WHERE user_id = ?', [$this->uid()]);
        return $r ? [$r['state'], json_dec($r['data'])] : ['', []];
    }

    public function setState(string $state, array $data = []): void
    {
        DB::upsert('user_states', ['user_id' => $this->uid(), 'state' => $state, 'data' => json_enc($data)], ['state', 'data']);
    }

    public function clearState(): void
    {
        DB::exec('DELETE FROM user_states WHERE user_id = ?', [$this->uid()]);
    }

    public function refreshUser(): void
    {
        $this->user = DB::row('SELECT * FROM users WHERE id = ?', [$this->uid()]) ?? $this->user;
    }
}
