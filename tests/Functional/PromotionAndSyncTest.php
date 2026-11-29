<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Auth\User;

final class PromotionAndSyncTest extends ApiTestCase
{
    private function vote(User $user, string $playerId, string $proposalId): void
    {
        $this->actAs($user);
        $this->write('merge', 'votes/'.$playerId, ['v' => [$proposalId => 1]]);
        $this->assertOk();
    }

    public function testMajorityOfApprovedPlayersPromotesProposal(): void
    {
        $u1 = $this->createPlayer('p1', 'Honza');
        $u2 = $this->createPlayer('p2', 'Pepa');
        $this->createPlayer('p3', 'Franta');
        // Hidden and pending players do not count towards the majority.
        $this->putDoc('players', 'p4', ['id' => 'p4', 'nick' => 'Skryty', 'hidden' => true]);
        $this->createPlayer('p5', 'Cekatel', pending: true);
        $this->putDoc('games', 'klasika', ['id' => 'klasika', 'name' => 'Klasika', 'order' => 4]);
        self::assertNotNull($u1);
        self::assertNotNull($u2);

        $this->actAs($u1);
        $this->write('set', 'proposals/x1', ['name' => 'Nová hra', 'bonus' => 'AA', 'rules' => 'R']);
        $this->assertOk();

        $this->vote($u1, 'p1', 'x1');
        self::assertNull($this->docs()->get('games', 'x1'), '1 of 3 is not a majority');
        self::assertNotNull($this->docs()->get('proposals', 'x1'));

        $rev = $this->state()['rev'];
        $this->vote($u2, 'p2', 'x1');

        $game = $this->docs()->get('games', 'x1');
        self::assertNotNull($game, '2 of 3 promotes');
        self::assertEquals(
            ['id' => 'x1', 'name' => 'Nová hra', 'bonus' => 'AA', 'rules' => 'R', 'novinka' => true, 'author' => 'p1', 'order' => 5],
            $game,
        );
        self::assertNull($this->docs()->get('proposals', 'x1'), 'the proposal is deleted');

        // Pollers learn about the new game and the proposal tombstone.
        $delta = $this->state($rev);
        self::assertFalse($delta['full']);
        self::assertTrue(self::hasDoc($delta, 'proposals', 'x1'));
        self::assertNull(self::docIn($delta, 'proposals', 'x1'));
        self::assertSame('Nová hra', self::docIn($delta, 'games', 'x1')['name'] ?? null);
        self::assertGreaterThan($rev, $delta['rev']);
    }

    public function testStateSinceReturnsOnlyNewerDocsAndTombstones(): void
    {
        $this->putDoc('games', 'old', ['id' => 'old', 'name' => 'Old']);
        $this->putDoc('games', 'gone', ['id' => 'gone', 'name' => 'Gone']);
        $rev = $this->docs()->currentRev();
        $this->putDoc('games', 'new', ['id' => 'new', 'name' => 'New', 'rules' => '']);
        $this->docs()->delete('games', 'gone');

        $delta = $this->state($rev);
        self::assertFalse($delta['full']);
        self::assertSame([
            ['c' => 'games', 'id' => 'new', 'data' => ['id' => 'new', 'name' => 'New', 'rules' => '']],
            ['c' => 'games', 'id' => 'gone', 'data' => null],
        ], array_map(static fn (array $d) => ['c' => $d['c'], 'id' => $d['id'], 'data' => $d['data']], $delta['docs']));
        self::assertSame($this->docs()->currentRev(), $delta['rev']);

        // A full sync omits tombstones.
        $full = $this->state();
        self::assertTrue($full['full']);
        self::assertTrue(self::hasDoc($full, 'games', 'old'));
        self::assertFalse(self::hasDoc($full, 'games', 'gone'));

        // Nothing new since the latest revision.
        self::assertSame([], $this->state($delta['rev'])['docs']);

        // A revision from the future (restored server) forces a full resync.
        self::assertTrue($this->state($delta['rev'] + 1000)['full']);
    }

    public function testPendingPlayerUpdateIsATombstoneForAnonymousPollers(): void
    {
        $this->putDoc('games', 'klasika', ['id' => 'klasika', 'name' => 'Klasika']); // since=0 would mean a full sync
        $rev = $this->docs()->currentRev();
        $this->createPlayer('p1', 'Cekatel', pending: true);

        $delta = $this->state($rev);
        self::assertTrue(self::hasDoc($delta, 'players', 'p1'));
        self::assertNull(self::docIn($delta, 'players', 'p1'));
    }

    public function testEmptyObjectsSurviveTheApi(): void
    {
        $this->putDoc('tournaments', 't1', ['id' => 't1', 'scores' => new \stdClass(), 'playerIds' => []]);

        $this->client->request('GET', '/api/state');
        self::assertStringContainsString('"scores":{},"playerIds":[]', (string) $this->client->getResponse()->getContent());
    }
}
