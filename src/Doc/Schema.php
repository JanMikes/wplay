<?php

declare(strict_types=1);

namespace App\Doc;

/**
 * The domain model, enforced on every stored document (admins included): known fields only,
 * typed, bounded. See docs/DOMAIN.md. A violation is an AccessDenied (HTTP 403).
 *
 * Type DSL: 'id' | 'id?' | 'str:N' | 'date' | 'int:min:max' | 'int?:min:max' | 'num:min:max' | 'bool'
 *           | ['enum', ...values] | ['list', type, maxLen] | ['map', valueType, maxKeys] (keys are ids)
 *           | ['obj', [field => type]] | ['nullable', type]
 */
final class Schema
{
    private const int BIG = 1_000_000_000;
    private const int TS_MAX = 9_999_999_999_999;

    /** @return array<string, mixed> */
    private static function model(string $collection): array
    {
        $timeout = ['nullable', ['obj', ['p' => 'id', 'until' => 'int:0:'.self::TS_MAX, 'resume' => 'bool']]];

        return match ($collection) {
            'players' => [
                'id' => 'id', 'nick' => 'str:20', 'avatar' => 'int:0:19', 'color' => 'int:0:99', 'glyph' => 'int:0:99',
                'hidden' => 'bool', 'pending' => 'bool', 'uid' => 'id?',
            ],
            'tournaments' => [
                'id' => 'id', 'name' => 'str:80', 'date' => 'date', 'place' => 'str:80', 'season' => 'str:9',
                'seq' => 'int:0:'.self::BIG, 'createdAt' => 'int:0:'.self::TS_MAX,
                'status' => ['enum', 'planned', 'live', 'done'], 'league' => 'bool', 'tiebreakBonus' => 'bool',
                'levelMin' => 'num:0:600', 'blinds' => 'str:600',
                'gameIds' => ['list', 'id', 30], 'playerIds' => ['list', 'id', 60],
                'scores' => ['map', ['map', ['nullable', 'int:0:100'], 30], 60],
                'bonus' => ['map', ['map', 'int:0:100', 30], 60],
                'buyIn' => ['nullable', 'int:0:'.self::BIG], 'payout' => ['list', ['nullable', 'int:0:'.self::BIG], 3],
                'jackpotFee' => 'int:0:'.self::BIG,
                'live' => ['obj', [
                    'gameIndex' => 'int:0:30', 'level' => 'int:0:200', 'running' => 'bool',
                    'startedAt' => 'num:0:'.self::TS_MAX, 'remaining' => 'num:0:'.self::TS_MAX,
                    'times' => ['map', 'int:0:10', 60], 'timeout' => $timeout,
                ]],
            ],
            'games' => [
                'id' => 'id', 'name' => 'str:40', 'bonus' => 'str:40', 'rules' => 'str:8000',
                'order' => 'num:0:'.self::BIG, 'novinka' => 'bool', 'author' => ['nullable', 'id'],
            ],
            'settings' => [
                'id' => 'id', 'liveId' => 'id?', 'paySplit2' => ['list', 'num:0:100', 3],
                'jackpotFee' => 'int:0:'.self::BIG, 'jackpotStart' => 'int:0:'.self::BIG,
                // spec "Datový model": payouts[buyIn][players] = [1st, 2nd, per-game win]
                'payouts' => ['map', ['map', ['list', ['nullable', 'int:0:'.self::BIG], 3], 100], 20],
            ],
            'jackpot' => [
                'id' => 'id', 'pid' => 'id', 'tid' => 'id', 'amount' => 'int:0:'.self::BIG, 'ts' => 'int:0:'.self::TS_MAX,
            ],
            'proposals' => [
                'id' => 'id', 'name' => 'str:40', 'bonus' => 'str:40', 'rules' => 'str:8000',
                'by' => ['nullable', 'id'], 'uid' => ['nullable', 'id'], 'ts' => 'int:0:'.self::TS_MAX,
            ],
            'votes' => ['pid' => 'id', 'v' => ['map', 'int:0:1', 500]],
            default => throw new AccessDenied('Neznámá kolekce.'),
        };
    }

    /** @param array<string, mixed> $doc */
    public static function validate(string $collection, string $id, array $doc): void
    {
        if ('settings' === $collection && 'main' !== $id) {
            throw new AccessDenied('Nastavení má jen dokument „main“.');
        }
        self::check(['obj', self::model($collection)], $doc, $collection);
    }

    private static function check(mixed $type, mixed $v, string $at): void
    {
        $fail = static fn () => throw new AccessDenied("Neplatná hodnota: {$at}");

        if (\is_array($type)) {
            switch ($type[0]) {
                case 'nullable':
                    if (null !== $v) {
                        self::check($type[1], $v, $at);
                    }

                    return;
                case 'enum':
                    \in_array($v, \array_slice($type, 1), true) || $fail();

                    return;
                case 'list':
                    (\is_array($v) && array_is_list($v) && \count($v) <= $type[2]) || $fail();
                    foreach ($v as $i => $x) {
                        self::check($type[1], $x, "{$at}[{$i}]");
                    }

                    return;
                case 'map':
                    DeepMerge::isObject($v) || [] === $v || $fail();
                    $a = DeepMerge::toArray($v);
                    \count($a) <= $type[2] || $fail();
                    foreach ($a as $k => $x) {
                        DocPath::validId((string) $k) || $fail();
                        self::check($type[1], $x, "{$at}.{$k}");
                    }

                    return;
                case 'obj':
                    DeepMerge::isObject($v) || [] === $v || $fail();
                    foreach (DeepMerge::toArray($v) as $k => $x) {
                        isset($type[1][$k]) || throw new AccessDenied("Neznámé pole: {$at}.{$k}");
                        self::check($type[1][$k], $x, "{$at}.{$k}");
                    }

                    return;
            }
        }

        $parts = explode(':', (string) $type);
        match ($parts[0]) {
            'id' => (\is_string($v) && DocPath::validId($v)) || $fail(),
            'id?' => (\is_string($v) && ('' === $v || DocPath::validId($v))) || null === $v || $fail(),
            'str' => (\is_string($v) && mb_strlen($v) <= (int) $parts[1]) || $fail(),
            'date' => (\is_string($v) && ('' === $v || 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $v))) || null === $v || $fail(),
            'bool' => \is_bool($v) || $fail(),
            'int' => (\is_int($v) && $v >= (int) $parts[1] && $v <= (int) $parts[2]) || $fail(),
            'num' => ((\is_int($v) || \is_float($v)) && is_finite((float) $v) && $v >= (float) $parts[1] && $v <= (float) $parts[2]) || $fail(),
            default => throw new \LogicException("Unknown schema type {$type}"),
        };
    }
}
