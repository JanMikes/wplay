<?php

declare(strict_types=1);

namespace App\Bus;

/** A malformed command payload (HTTP 400). Business rule violations are App\Doc\AccessDenied (403). */
final class InvalidCommand extends \InvalidArgumentException
{
}
