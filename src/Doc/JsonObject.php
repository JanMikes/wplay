<?php

declare(strict_types=1);

namespace App\Doc;

/**
 * Helpers for JSON objects as `Json` decodes them: associative arrays, or \stdClass when empty.
 */
final class JsonObject
{
    public static function isObject(mixed $value): bool
    {
        return $value instanceof \stdClass || (\is_array($value) && [] !== $value && !array_is_list($value));
    }

    /**
     * The value to store for a JSON object: an empty one stays `{}` (see Json).
     *
     * @param array<string, mixed> $a
     *
     * @return array<string, mixed>|\stdClass
     */
    public static function obj(array $a): array|\stdClass
    {
        return [] === $a ? new \stdClass() : $a;
    }

    /** @return array<string, mixed> */
    public static function toArray(mixed $object): array
    {
        return $object instanceof \stdClass ? get_object_vars($object) : (\is_array($object) ? $object : []);
    }
}
