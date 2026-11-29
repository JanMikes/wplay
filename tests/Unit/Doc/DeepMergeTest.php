<?php

declare(strict_types=1);

namespace App\Tests\Unit\Doc;

use App\Doc\DeepMerge;
use App\Doc\Json;
use PHPUnit\Framework\TestCase;

final class DeepMergeTest extends TestCase
{
    /** Merge two JSON documents and return the JSON result. */
    private static function merge(string $base, string $patch): string
    {
        $b = DeepMerge::toArray(Json::decode($base));
        $p = DeepMerge::toArray(Json::decode($patch));

        return Json::encodeDoc(DeepMerge::merge($b, $p));
    }

    public function testObjectsMergeRecursively(): void
    {
        self::assertSame(
            '{"name":"T","scores":{"p1":{"g1":3,"g2":5},"p2":{"g1":1}}}',
            self::merge('{"name":"T","scores":{"p1":{"g1":3},"p2":{"g1":1}}}', '{"scores":{"p1":{"g2":5}}}'),
        );
    }

    public function testListsReplace(): void
    {
        self::assertSame('{"ids":["c"]}', self::merge('{"ids":["a","b"]}', '{"ids":["c"]}'));
        self::assertSame('{"ids":[]}', self::merge('{"ids":["a","b"]}', '{"ids":[]}'));
    }

    public function testScalarsAndNullReplace(): void
    {
        self::assertSame('{"a":2,"b":null,"c":"x"}', self::merge('{"a":1,"b":{"x":1},"c":{"y":2}}', '{"a":2,"b":null,"c":"x"}'));
    }

    public function testObjectReplacesScalar(): void
    {
        self::assertSame('{"a":{"x":1}}', self::merge('{"a":5}', '{"a":{"x":1}}'));
    }

    public function testMergeIntoEmptyStdClassObject(): void
    {
        self::assertSame('{"scores":{"p1":{"g1":4}}}', self::merge('{"scores":{}}', '{"scores":{"p1":{"g1":4}}}'));
    }

    public function testMergingEmptyObjectKeepsAnObject(): void
    {
        self::assertSame('{"scores":{}}', self::merge('{"scores":{}}', '{"scores":{}}'));
        self::assertSame('{"scores":{"p1":1}}', self::merge('{"scores":{"p1":1}}', '{"scores":{}}'));
    }

    public function testNewKeysAreAdded(): void
    {
        self::assertSame('{"a":1,"b":{"c":[]}}', self::merge('{"a":1}', '{"b":{"c":[]}}'));
    }

    public function testIsObject(): void
    {
        self::assertTrue(DeepMerge::isObject(new \stdClass()));
        self::assertTrue(DeepMerge::isObject(['a' => 1]));
        self::assertFalse(DeepMerge::isObject([]));
        self::assertFalse(DeepMerge::isObject([1, 2]));
        self::assertFalse(DeepMerge::isObject('x'));
        self::assertFalse(DeepMerge::isObject(null));
    }
}
