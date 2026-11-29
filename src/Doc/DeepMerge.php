<?php

declare(strict_types=1);

namespace App\Doc;

/**
 * Same semantics as the artifact runtime's `update`: JSON objects merge recursively,
 * everything else (scalars, null, lists) replaces the old value.
 * Objects are associative arrays, or \stdClass when empty (see Json).
 */
final class DeepMerge
{
    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $patch
     *
     * @return array<string, mixed>
     */
    public static function merge(array $base, array $patch): array
    {
        foreach ($patch as $key => $value) {
            $key = (string) $key;
            if (self::isObject($value) && isset($base[$key]) && self::isObject($base[$key])) {
                $merged = self::merge(self::toArray($base[$key]), self::toArray($value));
                $base[$key] = [] === $merged ? new \stdClass() : $merged;
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }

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
