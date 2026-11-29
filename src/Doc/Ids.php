<?php

declare(strict_types=1);

namespace App\Doc;

/** Document ids: validation, and new ids = a one-letter prefix + 8 hex chars (the format the UI has always used). */
final class Ids
{
    /** Ids of documents, players, games…: 1–64 of [A-Za-z0-9_-]. */
    public static function valid(string $id): bool
    {
        return 1 === preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id);
    }

    public static function new(string $prefix, DocumentStore $docs, string $collection): string
    {
        do {
            $id = $prefix.bin2hex(random_bytes(4));
        } while (null !== $docs->get($collection, $id));

        return $id;
    }
}
