<?php

declare(strict_types=1);

namespace App\Tests\Handler;

use App\Tournament\LiveClock;
use App\Tournament\LiveTableAction;
use App\Tournament\StartLiveTable;

/** spec "Živý stůl": the clock runs on the server's time; "time" = 2× per player per game. */
final class LiveTableTest extends HandlerTestCase
{
    private string $t;

    protected function setUp(): void
    {
        parent::setUp();
        $this->t = $this->tournament();
        $this->as($this->admin());
        $this->exec(StartLiveTable::class, ['tournamentId' => $this->t]);
    }

    private function act(string $action): void
    {
        $this->exec(LiveTableAction::class, ['tournamentId' => $this->t, 'action' => $action]);
    }

    /** @return array<string, mixed> */
    private function live(): array
    {
        return (array) $this->doc('tournaments', $this->t)['live'];
    }

    public function testLevelsAdvanceWithServerTimeAndStopOnTheLastOne(): void
    {
        $this->act('toggle');
        self::assertTrue($this->live()['running']);
        self::assertSame($this->nowMs(), $this->live()['startedAt']);

        $this->clock()->sleep(16 * 60);         // one 15-minute level + 1 minute
        $this->act('toggle');                   // pause
        self::assertFalse($this->live()['running']);
        self::assertSame(1, $this->live()['level']);
        self::assertSame(14 * 60_000, $this->live()['remaining']);

        $this->act('toggle');
        $this->clock()->sleep(3 * 15 * 60);     // far past the last of the 3 levels
        $state = LiveClock::state($this->doc('tournaments', $this->t), $this->nowMs());
        self::assertSame(2, $state['level']);
        self::assertSame(0, $state['remaining']);
    }

    public function testManualLevelChangesAreClamped(): void
    {
        $this->act('prev');
        self::assertSame(0, $this->live()['level']);
        $this->act('next');
        $this->act('next');
        $this->act('next');
        self::assertSame(2, $this->live()['level']);
        $this->act('reset');
        self::assertSame(15 * 60_000, $this->live()['remaining']);
    }

    public function testTimeIsLimitedToTwoPerPlayerPerGameAndOneAtATime(): void
    {
        $this->act('toggle');
        $this->act('time:ali');
        self::assertFalse($this->live()['running'], 'a time call stops the clock');
        self::assertSame(['p' => 'ali', 'until' => $this->nowMs() + 30_000, 'resume' => true], $this->live()['timeout']);
        $this->denied(LiveTableAction::class, ['tournamentId' => $this->t, 'action' => 'time:bob'], 'jiný time');

        $this->clock()->sleep(30);
        $this->act('timeend');
        self::assertNull($this->live()['timeout']);
        self::assertTrue($this->live()['running'], 'the clock resumes after the decision');

        $this->act('time:ali');
        $this->act('timeend');
        $this->denied(LiveTableAction::class, ['tournamentId' => $this->t, 'action' => 'time:ali'], 'vyčerpal');
        $this->act('timeend'); // idempotent when nothing runs
    }

    public function testNextGameResetsTimesBlindsAndClock(): void
    {
        $this->act('toggle');
        $this->act('next');
        $this->act('time:ali');
        $this->act('timeend');
        $this->act('time:ali');
        $this->act('timeend');

        $this->act('game:1');
        $live = $this->live();
        self::assertSame(1, $live['gameIndex']);
        self::assertSame(0, $live['level']);
        self::assertFalse($live['running']);
        self::assertEquals(new \stdClass(), $live['times'], 'every player has 2× time again in the new game');

        $this->act('time:ali');
        self::assertSame(['ali' => 1], (array) $this->live()['times']);
    }

    public function testInvalidActionsAreRefused(): void
    {
        $this->denied(LiveTableAction::class, ['tournamentId' => $this->t, 'action' => 'game:2'], 'hra');
        $this->denied(LiveTableAction::class, ['tournamentId' => $this->t, 'action' => 'time:zed'], 'nehraje');
        $this->denied(LiveTableAction::class, ['tournamentId' => $this->t, 'action' => 'explode'], 'Neznámá');

        $other = $this->tournament();
        $this->denied(LiveTableAction::class, ['tournamentId' => $other, 'action' => 'toggle'], 'neběží');
    }
}
