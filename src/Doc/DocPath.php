<?php

declare(strict_types=1);

namespace App\Doc;

final readonly class DocPath
{
    public const array COLLECTIONS = ['players', 'tournaments', 'games', 'settings', 'jackpot', 'proposals', 'votes'];

    private function __construct(public string $collection, public string $id)
    {
    }

    public static function parse(string $path): self
    {
        $parts = explode('/', $path);
        if (2 !== \count($parts) || !\in_array($parts[0], self::COLLECTIONS, true) || !self::validId($parts[1])) {
            throw new AccessDenied('Neplatná cesta dokumentu.');
        }

        return new self($parts[0], $parts[1]);
    }

    public static function validId(string $id): bool
    {
        return 1 === preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id);
    }

    public function __toString(): string
    {
        return $this->collection.'/'.$this->id;
    }
}
