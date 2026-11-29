<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Doc\AccessDenied;
use App\Doc\DeepMerge;

/**
 * The live-table clock and controls (spec "Živý stůl"), computed with the SERVER clock so a TV and
 * phones with skewed clocks agree. Same maths as the UI's liveCalc(): a level lasts levelMin
 * minutes, advances by itself while running and stays on the last level.
 */
final class LiveClock
{
    public const int TIMEOUT_MS = 30_000;
    public const int TIMES_PER_GAME = 2;
    public const string DEFAULT_BLINDS = '10/20, 20/40, 30/60, 50/100, 100/200, 200/400, 400/800, 500/1000, 1000/2000, 2000/4000';

    /**
     * @param array<string, mixed> $t
     *
     * @return array{level: int, remaining: int, duration: int, running: bool, levels: int}
     */
    public static function state(array $t, int $now): array
    {
        $live = DeepMerge::toArray($t['live'] ?? []);
        $levels = max(1, \count(self::blinds($t)));
        $duration = (int) (max(1, (float) ($t['levelMin'] ?? 15)) * 60_000);
        $level = (int) ($live['level'] ?? 0);
        $remaining = (int) ($live['remaining'] ?? $duration);
        $running = (bool) ($live['running'] ?? false);
        if ($running) {
            $elapsed = max(0, $now - (int) ($live['startedAt'] ?? $now));
            $level += intdiv($elapsed, $duration);
            $remaining = $duration - ($elapsed % $duration);
        }
        if ($level >= $levels) {
            $level = $levels - 1;
            if ($running) {
                $remaining = 0;
            }
        }

        return ['level' => $level, 'remaining' => $remaining, 'duration' => $duration, 'running' => $running, 'levels' => $levels];
    }

    /**
     * Applies one control action and returns the new `live` object.
     * Actions: toggle | next | prev | reset | game:<index> | time:<playerId> | timeend.
     *
     * @param array<string, mixed> $t
     *
     * @return array<string, mixed>
     */
    public static function apply(array $t, string $action, int $now): array
    {
        $live = DeepMerge::toArray($t['live'] ?? []);
        $c = self::state($t, $now);

        if ('toggle' === $action) {
            return $c['running']
                ? ['running' => false, 'level' => $c['level'], 'remaining' => $c['remaining']] + $live
                : ['running' => true, 'level' => $c['level'], 'startedAt' => $now - ($c['duration'] - $c['remaining'])] + $live;
        }
        if ('next' === $action || 'prev' === $action) {
            $level = max(0, min($c['levels'] - 1, $c['level'] + ('next' === $action ? 1 : -1)));

            return ['level' => $level, 'remaining' => $c['duration'], 'startedAt' => $now] + $live;
        }
        if ('reset' === $action) {
            return ['level' => $c['level'], 'remaining' => $c['duration'], 'startedAt' => $now] + $live;
        }
        if (1 === preg_match('/^game:(\d{1,2})$/', $action, $m)) {
            $index = (int) $m[1];
            if ($index >= \count((array) ($t['gameIds'] ?? []))) {
                throw new AccessDenied('Taková hra v turnaji není.');
            }

            // A new game: blinds back to level 1, clock stopped, every player has 2× time again.
            return ['gameIndex' => $index, 'level' => 0, 'remaining' => $c['duration'], 'running' => false, 'times' => new \stdClass(), 'timeout' => null];
        }
        if (1 === preg_match('/^time:([A-Za-z0-9_-]{1,64})$/', $action, $m)) {
            $player = $m[1];
            $times = DeepMerge::toArray($live['times'] ?? []);
            if (!\in_array($player, (array) ($t['playerIds'] ?? []), true)) {
                throw new AccessDenied('Hráč v turnaji nehraje.');
            }
            if (null !== ($live['timeout'] ?? null)) {
                throw new AccessDenied('Už běží jiný time.');
            }
            if ((int) ($times[$player] ?? 0) >= self::TIMES_PER_GAME) {
                throw new AccessDenied('Hráč už vyčerpal oba time v této hře.');
            }
            $times[$player] = (int) ($times[$player] ?? 0) + 1;

            return [
                'running' => false, 'level' => $c['level'], 'remaining' => $c['remaining'], 'times' => $times,
                'timeout' => ['p' => $player, 'until' => $now + self::TIMEOUT_MS, 'resume' => $c['running']],
            ] + $live;
        }
        if ('timeend' === $action) {
            $timeout = DeepMerge::toArray($live['timeout'] ?? []);
            if ([] === $timeout) {
                return $live; // already decided (e.g. two devices pressed it) — idempotent
            }
            $live['timeout'] = null;
            if (!empty($timeout['resume'])) {
                $live['running'] = true;
                $live['startedAt'] = $now - ($c['duration'] - (int) ($live['remaining'] ?? $c['duration']));
            }

            return $live;
        }

        throw new AccessDenied('Neznámá akce živého stolu.');
    }

    /**
     * @param array<string, mixed> $t
     *
     * @return list<string>
     */
    public static function blinds(array $t): array
    {
        $raw = (string) ($t['blinds'] ?? '') ?: self::DEFAULT_BLINDS;

        return array_values(array_filter(array_map('trim', explode(',', $raw)), static fn ($s) => '' !== $s));
    }
}
