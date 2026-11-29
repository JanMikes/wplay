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

    public function testAnExpiredTimeCallEndsByItselfAndTheClockResumesFromItsEnd(): void
    {
        $this->act('toggle');
        $this->clock()->sleep(60);              // 1 min into level 1 -> 14 min left
        $this->act('time:ali');
        $until = $this->nowMs() + 30_000;

        $this->clock()->sleep(90);              // nobody pressed "Rozhodnuto"; 60 s past the time call
        $state = LiveClock::state($this->doc('tournaments', $this->t), $this->nowMs());
        self::assertTrue($state['running'], 'readers see the clock running again after expiry');
        self::assertSame(14 * 60_000 - 60_000, $state['remaining'], 'resumed at `until`, not when someone noticed');

        $this->act('time:bob');                 // a new time call is allowed after expiry
        self::assertSame('bob', $this->live()['timeout']['p']);
        self::assertSame(14 * 60_000 - 60_000, $this->live()['remaining']);
        self::assertGreaterThan($until, $this->live()['timeout']['until']);
    }

    public function testLateTimeEndResumesFromTheEndOfTheTimeCall(): void
    {
        $this->act('toggle');
        $this->act('time:ali');
        $this->clock()->sleep(90);              // decided 60 s too late
        $this->act('timeend');
        self::assertNull($this->live()['timeout']);
        self::assertTrue($this->live()['running']);
        $state = LiveClock::state($this->doc('tournaments', $this->t), $this->nowMs());
        self::assertSame(15 * 60_000 - 60_000, $state['remaining'], 'the clock ran from `until`, not from the late decision');
    }

    public function testEarlyTimeEndResumesNow(): void
    {
        $this->act('toggle');
        $this->act('time:ali');
        $this->clock()->sleep(10);
        $this->act('timeend');
        $state = LiveClock::state($this->doc('tournaments', $this->t), $this->nowMs());
        self::assertSame(15 * 60_000, $state['remaining'], 'a decision before 30 s loses no level time');
    }

    public function testClockControlsAreRefusedWhileATimeCallRuns(): void
    {
        $this->act('toggle');
        $this->act('time:ali');
        foreach (['toggle', 'next', 'prev', 'reset'] as $action) {
            $this->denied(LiveTableAction::class, ['tournamentId' => $this->t, 'action' => $action], 'Běží time');
        }
        $this->clock()->sleep(31);              // expired -> controls work again
        $this->act('next');
        self::assertNull($this->live()['timeout']);
        self::assertSame(1, $this->live()['level']);
    }

    public function testTheSyncPayloadPublishesTheSameClockTheHandlersUse(): void
    {
        $this->clock()->sleep(3600);
        $state = self::getContainer()->get(\App\Doc\StateBuilder::class)->build(0, null);
        self::assertSame($this->nowMs(), $state['now'], 'the UI offset is computed against the handlers\' clock');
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
