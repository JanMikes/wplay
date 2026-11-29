<?php

declare(strict_types=1);

namespace App\Bus;

use App\Doc\JsonObject;
use App\Doc\Ids;

/** Typed, strict access to a decoded JSON command payload. Every getter throws InvalidCommand. */
final readonly class Payload
{
    /** @param array<string, mixed> $data */
    public function __construct(private array $data)
    {
    }

    public function has(string $key): bool
    {
        return \array_key_exists($key, $this->data);
    }

    public function string(string $key, int $max, int $min = 0): string
    {
        $v = $this->data[$key] ?? null;
        if (!\is_string($v)) {
            throw new InvalidCommand("{$key}: očekáván text.");
        }
        $v = trim($v);
        if (mb_strlen($v) < $min || mb_strlen($v) > $max) {
            throw new InvalidCommand("{$key}: délka {$min}–{$max} znaků.");
        }

        return $v;
    }

    public function optionalString(string $key, int $max, string $default = ''): string
    {
        return $this->has($key) && null !== $this->data[$key] ? $this->string($key, $max) : $default;
    }

    /** Raw text (not trimmed) — rules/blinds keep their formatting. */
    public function text(string $key, int $max): string
    {
        $v = $this->data[$key] ?? '';
        if (!\is_string($v) || mb_strlen($v) > $max) {
            throw new InvalidCommand("{$key}: text nejvýš {$max} znaků.");
        }

        return $v;
    }

    public function int(string $key, int $min, int $max): int
    {
        $v = $this->data[$key] ?? null;
        if (!\is_int($v) || $v < $min || $v > $max) {
            throw new InvalidCommand("{$key}: celé číslo {$min}–{$max}.");
        }

        return $v;
    }

    /** Like nullableInt(), but the key must be present: an explicit null means "clear", a missing key is an error. */
    public function requiredNullableInt(string $key, int $min, int $max): ?int
    {
        if (!$this->has($key)) {
            throw new InvalidCommand("{$key}: chybí (pro smazání pošli null).");
        }

        return $this->nullableInt($key, $min, $max);
    }

    public function nullableInt(string $key, int $min, int $max): ?int
    {
        return null === ($this->data[$key] ?? null) ? null : $this->int($key, $min, $max);
    }

    public function number(string $key, float $min, float $max): float|int
    {
        $v = $this->data[$key] ?? null;
        if (!(\is_int($v) || \is_float($v)) || $v < $min || $v > $max) {
            throw new InvalidCommand("{$key}: číslo {$min}–{$max}.");
        }

        return $v;
    }

    public function bool(string $key, ?bool $default = null): bool
    {
        $v = $this->data[$key] ?? $default;
        if (!\is_bool($v)) {
            throw new InvalidCommand("{$key}: očekáváno ano/ne.");
        }

        return $v;
    }

    public function id(string $key): string
    {
        $v = $this->data[$key] ?? null;
        if (!\is_string($v) || !Ids::valid($v)) {
            throw new InvalidCommand("{$key}: neplatné id.");
        }

        return $v;
    }

    public function optionalId(string $key): ?string
    {
        return null === ($this->data[$key] ?? null) || '' === $this->data[$key] ? null : $this->id($key);
    }

    /** @return list<string> */
    public function ids(string $key, int $max): array
    {
        $v = $this->data[$key] ?? null;
        if (!\is_array($v) || !array_is_list($v) || \count($v) > $max) {
            throw new InvalidCommand("{$key}: seznam nejvýš {$max} id.");
        }
        foreach ($v as $id) {
            if (!\is_string($id) || !Ids::valid($id)) {
                throw new InvalidCommand("{$key}: neplatné id.");
            }
        }

        return array_values(array_unique($v));
    }

    /** @return list<int|null> exactly $count entries */
    public function nullableIntList(string $key, int $count, int $min, int $max): array
    {
        $v = $this->data[$key] ?? null;
        if (!\is_array($v) || !array_is_list($v) || \count($v) !== $count) {
            throw new InvalidCommand("{$key}: očekáváno {$count} hodnot.");
        }
        foreach ($v as $x) {
            if (null !== $x && (!\is_int($x) || $x < $min || $x > $max)) {
                throw new InvalidCommand("{$key}: celá čísla {$min}–{$max}.");
            }
        }

        return $v;
    }

    /** @return list<float|int> exactly $count entries */
    public function numberList(string $key, int $count, float $min, float $max): array
    {
        $v = $this->data[$key] ?? null;
        if (!\is_array($v) || !array_is_list($v) || \count($v) !== $count) {
            throw new InvalidCommand("{$key}: očekáváno {$count} čísel.");
        }
        foreach ($v as $x) {
            if (!(\is_int($x) || \is_float($x)) || $x < $min || $x > $max) {
                throw new InvalidCommand("{$key}: čísla {$min}–{$max}.");
            }
        }

        return $v;
    }

    /** @param array<string, mixed>|\stdClass $raw */
    public static function from(array|\stdClass $raw): self
    {
        return new self(JsonObject::toArray($raw));
    }
}
