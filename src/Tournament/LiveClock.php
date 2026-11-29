<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Doc\AccessDenied;
use App\Doc\JsonObject;

/**
 * The live-table clock and controls (spec "Živý stůl"), computed with the SERVER clock so a TV and
 * phones with skewed clocks agree. Same maths as the UI's liveCalc(): a level lasts levelMin
 * minutes, advances by itself while running and stays on the last level.
 *
 * A "time" call stops the clock for 30 s. It ends when an admin decides ("timeend") or by itself
 * at `until` — whichever is first; the clock then resumes from that moment. Every reader (state())
 * and every action sees the expired call as already ended, so nobody has to send "timeend".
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
        $live = self::effective($t, $now);
        $levels = max(1, \count(self::blinds($t)));
        $duration = self::duration($t);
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
        $live = self::effective($t, $now);
        $t['live'] = $live;
        $c = self::state($t, $now);
        $timeoutRuns = null !== ($live['timeout'] ?? null);
        if ($timeoutRuns && \in_array($action, ['toggle', 'next', 'prev', 'reset'], true)) {
            throw new AccessDenied('Běží time – nejdřív ho ukonči tlačítkem „Rozhodnuto“.');
        }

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
            $times = JsonObject::toArray($live['times'] ?? []);
            if (!\in_array($player, (array) ($t['playerIds'] ?? []), true)) {
                throw new AccessDenied('Hráč v turnaji nehraje.');
            }
            if ($timeoutRuns) {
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
            // already decided or already expired (effective() ended it) — idempotent
            return $timeoutRuns ? self::endTimeout($live, $now, self::duration($t)) : $live;
        }

        throw new AccessDenied('Neznámá akce živého stolu.');
    }

    /**
     * The stored `live` object with an expired time call already ended (resumed from `until`).
     *
     * @param array<string, mixed> $t
     *
     * @return array<string, mixed>
     */
    public static function effective(array $t, int $now): array
    {
        $live = JsonObject::toArray($t['live'] ?? []);
        $timeout = JsonObject::toArray($live['timeout'] ?? []);
        if ([] !== $timeout && (int) ($timeout['until'] ?? 0) <= $now) {
            $live = self::endTimeout($live, (int) $timeout['until'], self::duration($t));
        }

        return $live;
    }

    /**
     * Ends the running time call at $at (never later than its `until`).
     *
     * @param array<string, mixed> $live
     *
     * @return array<string, mixed>
     */
    private static function endTimeout(array $live, int $at, int $duration): array
    {
        $timeout = JsonObject::toArray($live['timeout'] ?? []);
        $at = min($at, (int) ($timeout['until'] ?? $at));
        $live['timeout'] = null;
        if (!empty($timeout['resume'])) {
            $live['running'] = true;
            $live['startedAt'] = $at - ($duration - (int) ($live['remaining'] ?? $duration));
        }

        return $live;
    }

    /** @param array<string, mixed> $t */
    private static function duration(array $t): int
    {
        return (int) (max(1, (float) ($t['levelMin'] ?? 15)) * 60_000);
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
