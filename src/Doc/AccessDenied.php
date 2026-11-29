<?php

declare(strict_types=1);

namespace App\Doc;

/** Mapped to HTTP 403 {"code":"invalid_argument"} — the code the UI toasts as "no permission". */
final class AccessDenied extends \RuntimeException
{
}
