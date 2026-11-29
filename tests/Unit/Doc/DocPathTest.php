<?php

declare(strict_types=1);

namespace App\Tests\Unit\Doc;

use App\Doc\AccessDenied;
use App\Doc\DocPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DocPathTest extends TestCase
{
    public function testParsesValidPath(): void
    {
        $p = DocPath::parse('tournaments/t_2026-01');

        self::assertSame('tournaments', $p->collection);
        self::assertSame('t_2026-01', $p->id);
        self::assertSame('tournaments/t_2026-01', (string) $p);
    }

    public function testAllCollectionsAreAccepted(): void
    {
        foreach (DocPath::COLLECTIONS as $c) {
            self::assertSame($c, DocPath::parse($c.'/x1')->collection);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function invalidPaths(): iterable
    {
        yield 'unknown collection' => ['emails/x'];
        yield 'no id' => ['players'];
        yield 'empty id' => ['players/'];
        yield 'nested' => ['players/a/b'];
        yield 'dot in id' => ['players/a.b'];
        yield 'traversal' => ['players/..'];
        yield 'space' => ['players/a b'];
        yield 'too long id' => ['players/'.str_repeat('a', 65)];
        yield 'empty' => [''];
    }

    #[DataProvider('invalidPaths')]
    public function testRejectsInvalidPath(string $path): void
    {
        $this->expectException(AccessDenied::class);
        DocPath::parse($path);
    }

    public function testValidId(): void
    {
        self::assertTrue(DocPath::validId(str_repeat('a', 64)));
        self::assertTrue(DocPath::validId('A-z_9'));
        self::assertFalse(DocPath::validId(''));
        self::assertFalse(DocPath::validId('é'));
    }
}
