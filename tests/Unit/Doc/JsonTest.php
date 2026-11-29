<?php

declare(strict_types=1);

namespace App\Tests\Unit\Doc;

use App\Doc\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class JsonTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function roundTrips(): iterable
    {
        yield 'empty object' => ['{}'];
        yield 'empty list' => ['[]'];
        yield 'empty object vs list side by side' => ['{"scores":{},"playerIds":[]}'];
        yield 'nested empty objects' => ['{"scores":{"p1":{},"p2":{"g1":3}},"live":{"times":{}}}'];
        yield 'empty object inside list' => ['{"a":[{},[],{"b":{}}]}'];
        yield 'null, bool and floats' => ['{"a":null,"b":true,"c":1.0,"d":43.3}'];
        yield 'unicode and slashes' => ['{"name":"Prémiovka","rules":"a/b"}'];
    }

    #[DataProvider('roundTrips')]
    public function testRoundTripIsExact(string $json): void
    {
        self::assertSame($json, Json::encode(Json::decode($json)));
    }

    public function testDecodeShapes(): void
    {
        $doc = Json::decode('{"scores":{},"playerIds":[],"x":{"y":1}}');

        self::assertIsArray($doc);
        self::assertInstanceOf(\stdClass::class, $doc['scores']);
        self::assertSame([], $doc['playerIds']);
        self::assertSame(['y' => 1], $doc['x']);
    }

    public function testEncodeDocKeepsEmptyRootAnObject(): void
    {
        self::assertSame('{}', Json::encodeDoc([]));
        self::assertSame('{"a":1}', Json::encodeDoc(['a' => 1]));
    }

    public function testInvalidJsonThrows(): void
    {
        $this->expectException(\JsonException::class);
        Json::decode('{nope');
    }
}
