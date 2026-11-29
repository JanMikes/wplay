<?php

declare(strict_types=1);

namespace App\Doc;

/** New document ids: a one-letter prefix + 8 hex chars (the format the UI has always used). */
final class Ids
{
    public static function new(string $prefix, DocumentStore $docs, string $collection): string
    {
        do {
            $id = $prefix.bin2hex(random_bytes(4));
        } while (null !== $docs->get($collection, $id));

        return $id;
    }
}
