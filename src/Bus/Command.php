<?php

declare(strict_types=1);

namespace App\Bus;

/**
 * A business intent, handled by exactly one handler on the command bus. Commands exposed over
 * HTTP are listed in CommandRegistry and built from the request payload by fromPayload().
 */
interface Command
{
    public static function fromPayload(Payload $p): static;
}
