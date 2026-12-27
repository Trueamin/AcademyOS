<?php
declare(strict_types=1);

namespace App\Services\Ai;

/** Provider/transport failure. The message is safe to log, never shown raw to learners. */
final class AiException extends \RuntimeException
{
}
