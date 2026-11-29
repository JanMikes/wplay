<?php

declare(strict_types=1);

namespace App\Account;

/** Event: a claim link (admin) or reset link (self-service) should be e-mailed. */
final readonly class ClaimLinkMailRequested
{
    public function __construct(
        public string $email,
        public string $nick,
        public string $url,
        public string $expires,
        public bool $reset,
    ) {
    }
}
