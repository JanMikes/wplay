<?php

declare(strict_types=1);

namespace App\Doc;

/**
 * JSON codec that keeps the object/list distinction PHP arrays lose:
 * non-empty objects -> associative arrays, EMPTY objects -> \stdClass, lists -> lists.
 * So `{"scores":{}}` and `{"playerIds":[]}` both round-trip exactly.
 */
final class Json
{
    public static function decode(string $json): mixed
    {
        return self::normalize(json_decode($json, false, 64, \JSON_THROW_ON_ERROR));
    }

    public static function encode(mixed $value): string
    {
        return json_encode($value, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * Encode a document root: always a JSON object, even when empty.
     *
     * @param array<string, mixed> $doc
     */
    public static function encodeDoc(array $doc): string
    {
        return self::encode([] === $doc ? new \stdClass() : $doc);
    }

    public static function normalize(mixed $v): mixed
    {
        if ($v instanceof \stdClass) {
            $a = get_object_vars($v);
            if ([] === $a) {
                return new \stdClass();
            }
            foreach ($a as $k => $x) {
                $a[$k] = self::normalize($x);
            }

            return $a;
        }
        if (\is_array($v)) {
            return array_map(self::normalize(...), $v);
        }

        return $v;
    }
}
