<?php
declare(strict_types=1);

namespace App\Bot;

/**
 * Base class for every bot feature.  A module owns one callback prefix
 * (e.g. "pa" → callbacks "pa:view:12"), may react to text while a conversation
 * state is active, may react to slash commands, and may contribute buttons to
 * the main menu.  Register new modules in config/modules.php.
 */
abstract class Module
{
    /** Callback prefix, 1–3 chars (keeps callback_data short). */
    abstract public static function prefix(): string;

    /** Handle an inline-button press. */
    public function callback(Ctx $c, string $action, array $args): void
    {
    }

    /** Text message while one of this module's states is active. Return true if consumed. */
    public function onText(Ctx $c, string $state, array $data): bool
    {
        return false;
    }

    /** States owned by this module (used for routing text input). */
    public function states(): array
    {
        return [];
    }

    /** Slash commands: return true if handled. */
    public function onCommand(Ctx $c, string $cmd, string $arg): bool
    {
        return false;
    }

    /** Commands to register in Telegram's command menu: ['cmd' => 'description']. */
    public function commands(): array
    {
        return [];
    }

    /**
     * Buttons for the main menu. Return rows: [ [order, [btn, btn]], ... ].
     * Lower order = higher on screen.
     */
    public function menuRows(Ctx $c): array
    {
        return [];
    }

    /** Free text with no active state (used by the AI mentor in Part 2). Return true if consumed. */
    public function onFreeText(Ctx $c): bool
    {
        return false;
    }
}
