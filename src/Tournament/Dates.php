<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Doc\AccessDenied;

final class Dates
{
    /** '' (no date) or a real calendar date YYYY-MM-DD. */
    public static function assertValid(string $date): void
    {
        if ('' === $date) {
            return;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (false === $d || $d->format('Y-m-d') !== $date) {
            throw new AccessDenied('Neplatné datum.');
        }
    }
}
