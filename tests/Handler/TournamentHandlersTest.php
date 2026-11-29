<?php

declare(strict_types=1);

namespace App\Tests\Handler;

use App\Tournament\CreateTournament;
use App\Tournament\DeleteTournament;
use App\Tournament\FinishTournament;
use App\Tournament\RecordGameResult;
use App\Tournament\SetBonus;
use App\Tournament\StartLiveTable;
use App\Tournament\UpdateTournamentSettings;

final class TournamentHandlersTest extends HandlerTestCase
{
    public function testCreateTournamentComputesServerOwnedFields(): void
    {
        $this->docs()->put('settings', 'main', ['id' => 'main', 'liveId' => '', 'jackpotFee' => 70]);
        $this->docs()->put('tournaments', 'old', ['id' => 'old', 'name' => 'Old', 'seq' => 4, 'status' => 'done']);

        $id = $this->tournament();
        $t = $this->doc('tournaments', $id);

        self::assertSame(5, $t['seq']);
        self::assertSame($this->nowMs(), $t['createdAt']);
        self::assertSame(70, $t['jackpotFee'], 'the fee valid when founded is stored on the tournament');
        self::assertSame('planned', $t['status']);
        self::assertSame(['klasika', 'omaha'], $t['gameIds']);
        self::assertInstanceOf(\stdClass::class, $t['scores'], 'scores stay a JSON object');
    }

    public function testCustomSplitIsRememberedInSettings(): void
    {
        $this->player('ali', account: false);
        $this->player('bob', account: false);
        $this->game('klasika');
        $this->as($this->admin());
        $this->exec(CreateTournament::class, [
            'name' => 'T', 'gameIds' => ['klasika'], 'playerIds' => ['ali', 'bob'], 'levelMin' => 20, 'blinds' => '10/20',
            'buyIn' => 500, 'payout' => [500, 250, 250], 'paySplit' => [50, 25, 25],
        ]);
        self::assertSame([50, 25, 25], $this->doc('settings', 'main')['paySplit2']);
    }

    public function testCreateRefusesUnapprovedNovinkaHiddenPlayersAndTooFewPlayers(): void
    {
        $this->player('ali', account: false);
        $this->player('bob', account: false);
        $this->docs()->put('players', 'gone', ['id' => 'gone', 'nick' => 'Gone', 'hidden' => true]);
        $this->game('klasika');
        $this->game('nova', novinka: true);
        $this->as($this->admin());
        $base = ['name' => 'T', 'levelMin' => 15, 'blinds' => '10/20', 'buyIn' => 1000, 'payout' => [null, null, null]];

        $this->denied(CreateTournament::class, $base + ['gameIds' => ['nova'], 'playerIds' => ['ali', 'bob']], 'nelze hrát');
        $this->denied(CreateTournament::class, $base + ['gameIds' => ['klasika'], 'playerIds' => ['ali', 'gone']], 'nemůže hrát');
        $this->denied(CreateTournament::class, $base + ['gameIds' => ['klasika'], 'playerIds' => ['ali']], 'alespoň 2');
        $this->denied(CreateTournament::class, $base + ['gameIds' => ['klasika'], 'playerIds' => ['ali', 'bob'], 'date' => '2026-02-30'], 'datum');
    }

    public function testOnlyAdminsManageTournaments(): void
    {
        $id = $this->tournament();
        $this->as($this->player('ali2'));
        $this->denied(FinishTournament::class, ['tournamentId' => $id], 'správce');
        $this->denied(RecordGameResult::class, ['tournamentId' => $id, 'playerId' => 'ali', 'gameId' => 'klasika', 'points' => 0], 'správce');
        $this->as(null);
        $this->denied(DeleteTournament::class, ['tournamentId' => $id], 'přihlášený');
    }

    public function testRecordGameResultEnforcesThePointsRange(): void
    {
        $id = $this->tournament(); // 3 players -> points 0..2 (spec "Výpočty")
        $this->as($this->admin());
        $cell = ['tournamentId' => $id, 'playerId' => 'ali', 'gameId' => 'klasika'];

        $this->denied(RecordGameResult::class, $cell + ['points' => 3], '0 až 2');
        $this->denied(RecordGameResult::class, ['playerId' => 'zed'] + $cell + ['points' => 1], 'nehraje');
        $this->denied(RecordGameResult::class, ['gameId' => 'kinder'] + $cell + ['points' => 1], 'není');

        $this->exec(RecordGameResult::class, $cell + ['points' => 2, 'bonus' => 1]);
        $t = $this->doc('tournaments', $id);
        self::assertSame(2, $t['scores']['ali']['klasika']);
        self::assertSame(1, $t['bonus']['ali']['klasika']);

        // points null clears the result (undo a knockout); a missing bonus keeps it
        $this->exec(RecordGameResult::class, $cell + ['points' => null]);
        $t = $this->doc('tournaments', $id);
        self::assertNull($t['scores']['ali']['klasika']);
        self::assertSame(1, $t['bonus']['ali']['klasika']);

        $this->exec(SetBonus::class, $cell + ['bonus' => 3]);
        self::assertSame(3, $this->doc('tournaments', $id)['bonus']['ali']['klasika']);
    }

    public function testClearingAResultMustBeExplicit(): void
    {
        $id = $this->tournament();
        $this->as($this->admin());
        $cell = ['tournamentId' => $id, 'playerId' => 'ali', 'gameId' => 'klasika'];
        $this->exec(RecordGameResult::class, $cell + ['points' => 2]);
        try {
            $this->exec(RecordGameResult::class, $cell + ['bonus' => 1]); // no `points` key
            self::fail('a payload without `points` must be refused, not read as "clear the score"');
        } catch (\App\Bus\InvalidCommand $e) {
            self::assertStringContainsString('points', $e->getMessage());
        }
        self::assertSame(2, $this->doc('tournaments', $id)['scores']['ali']['klasika']);
    }

    public function testStartingALiveTableSendsThePreviousOneBackToPlanned(): void
    {
        $t1 = $this->tournament();
        $t2 = $this->tournament();
        $this->as($this->admin());

        $this->exec(StartLiveTable::class, ['tournamentId' => $t1]);
        self::assertSame('live', $this->doc('tournaments', $t1)['status']);
        self::assertSame(15 * 60_000, $this->doc('tournaments', $t1)['live']['remaining']);

        $this->exec(StartLiveTable::class, ['tournamentId' => $t2]);
        self::assertSame('planned', $this->doc('tournaments', $t1)['status']);
        self::assertSame('live', $this->doc('tournaments', $t2)['status']);
        self::assertSame($t2, $this->doc('settings', 'main')['liveId']);
    }

    public function testFinishAndDeleteClearTheLiveTable(): void
    {
        $t1 = $this->tournament();
        $this->as($this->admin());
        $this->exec(StartLiveTable::class, ['tournamentId' => $t1]);
        $this->exec(FinishTournament::class, ['tournamentId' => $t1]);
        self::assertSame('done', $this->doc('tournaments', $t1)['status']);
        self::assertFalse($this->doc('tournaments', $t1)['live']['running']);
        self::assertSame('', $this->doc('settings', 'main')['liveId']);
        $this->denied(StartLiveTable::class, ['tournamentId' => $t1], 'Dohraný');

        $t2 = $this->tournament();
        $this->exec(StartLiveTable::class, ['tournamentId' => $t2]);
        $this->exec(DeleteTournament::class, ['tournamentId' => $t2]);
        self::assertNull($this->docs()->get('tournaments', $t2));
        self::assertSame('', $this->doc('settings', 'main')['liveId']);
    }

    public function testUpdateSettingsKeepsResults(): void
    {
        $id = $this->tournament();
        $this->as($this->admin());
        $this->exec(RecordGameResult::class, ['tournamentId' => $id, 'playerId' => 'bob', 'gameId' => 'omaha', 'points' => 1]);
        $this->exec(UpdateTournamentSettings::class, [
            'tournamentId' => $id, 'name' => 'Finále', 'date' => '', 'levelMin' => 20, 'blinds' => '50/100',
            'league' => false, 'tiebreakBonus' => true, 'buyIn' => 500, 'payout' => [1000, 500, 100],
        ]);
        $t = $this->doc('tournaments', $id);
        self::assertSame(['Finále', '', false, true, [1000, 500, 100]], [$t['name'], $t['date'], $t['league'], $t['tiebreakBonus'], $t['payout']]);
        self::assertSame(1, $t['scores']['bob']['omaha']);
    }
}
