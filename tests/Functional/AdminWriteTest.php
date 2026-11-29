<?php

declare(strict_types=1);

namespace App\Tests\Functional;

final class AdminWriteTest extends ApiTestCase
{
    public function testAnonymousWriteIsDenied(): void
    {
        $this->write('set', 'games/g1', ['name' => 'X']);

        $this->assertDenied();
        self::assertNull($this->docs()->get('games', 'g1'));
    }

    public function testMissingApiHeaderIsDenied(): void
    {
        $this->actAs($this->createAdmin());

        $this->api('POST', '/api/doc', ['op' => 'set', 'path' => 'games/g1', 'data' => ['name' => 'X']], withHeader: false);

        $this->assertDenied();
        self::assertNull($this->docs()->get('games', 'g1'));
    }

    public function testRegularUserCannotWriteAdminCollections(): void
    {
        $this->actAs($this->createPlayer('p1', 'Honza'));

        foreach (['tournaments/t1', 'games/g1', 'settings/main', 'jackpot/j1'] as $path) {
            $this->write('set', $path, ['name' => 'X']);
            $this->assertDenied();
        }
    }

    public function testAdminWritesTournamentAndMergesPartialScores(): void
    {
        $this->actAs($this->createAdmin());

        $res = $this->write('set', 'tournaments/t1', '{"name":"Hrozen #1","status":"live","gameIds":["g1","g2"],"playerIds":["p1","p2"],"scores":{},"bonus":{}}');
        $this->assertOk();
        self::assertTrue($res['ok']);
        self::assertStringContainsString('"scores":{}', (string) $this->client->getResponse()->getContent());

        $this->write('merge', 'tournaments/t1', '{"scores":{"p1":{"g1":10}}}');
        $this->assertOk();
        $this->write('merge', 'tournaments/t1', '{"scores":{"p1":{"g2":7},"p2":{"g1":3}}}');
        $this->assertOk();

        $t = $this->docs()->get('tournaments', 't1');
        self::assertNotNull($t);
        self::assertSame(['p1' => ['g1' => 10, 'g2' => 7], 'p2' => ['g1' => 3]], $t['scores']);
        self::assertSame('t1', $t['id'], 'the server stamps the id');
        self::assertSame('Hrozen #1', $t['name']);
        self::assertInstanceOf(\stdClass::class, $t['bonus'], 'an empty object stays an object in storage');

        // A null score clears one cell; lists replace.
        $this->write('merge', 'tournaments/t1', '{"scores":{"p1":{"g2":null}},"playerIds":["p2"]}');
        $this->assertOk();
        $t = $this->docs()->get('tournaments', 't1');
        self::assertSame(['g1' => 10, 'g2' => null], $t['scores']['p1'] ?? null);
        self::assertSame(['p2'], $t['playerIds'] ?? null);
    }

    public function testAdminWriteIsSchemaChecked(): void
    {
        $this->actAs($this->createAdmin());

        $this->write('set', 'tournaments/t1', '{"name":"T","unknown":1}');
        $this->assertDenied();
        $this->write('merge', 'tournaments/t1', '{"scores":{"p1":{"g1":500}}}');
        $this->assertDenied();
        self::assertNull($this->docs()->get('tournaments', 't1'));
    }

    public function testAdminWritesGamesSettingsAndJackpot(): void
    {
        $this->actAs($this->createAdmin());

        $this->write('set', 'games/g1', ['name' => 'Klasika', 'bonus' => 'AA', 'order' => 1]);
        $this->assertOk();
        $this->write('set', 'settings/main', ['liveId' => 't1', 'paySplit2' => [50, 30, 20], 'jackpotFee' => 50]);
        $this->assertOk();
        $this->write('set', 'jackpot/j1', ['pid' => 'p1', 'tid' => 't1', 'amount' => 2500, 'ts' => 1763650000000]);
        $this->assertOk();

        self::assertSame('Klasika', $this->docs()->get('games', 'g1')['name'] ?? null);
        self::assertSame('t1', $this->docs()->get('settings', 'main')['liveId'] ?? null);
        self::assertSame(2500, $this->docs()->get('jackpot', 'j1')['amount'] ?? null);

        $this->write('set', 'settings/other', ['liveId' => '']);
        $this->assertDenied();

        $this->write('delete', 'games/g1');
        $this->assertOk();
        self::assertNull($this->docs()->get('games', 'g1'));
    }

    public function testInvalidRequestsAreRejected(): void
    {
        $this->actAs($this->createAdmin());

        $this->api('POST', '/api/doc', ['op' => 'drop', 'path' => 'games/g1']);
        $this->assertDenied();
        $this->write('set', 'emails/x', ['a' => 1]);
        $this->assertDenied();
        $this->api('POST', '/api/doc', '{"op":"set","path":"games/g1","data":[1,2]}');
        $this->assertDenied();
        $this->api('POST', '/api/doc', '{broken');
        self::assertResponseStatusCodeSame(400);
    }

    public function testAdminCannotSetUidOrPendingOnPlayers(): void
    {
        $owner = $this->createPlayer('p1', 'Honza', pending: true);
        $this->actAs($this->createAdmin());

        $this->write('set', 'players/p1', ['nick' => 'Honza2', 'avatar' => 3, 'uid' => 'u_hacker', 'pending' => false]);
        $this->assertOk();

        $p = $this->docs()->get('players', 'p1');
        self::assertSame('Honza2', $p['nick'] ?? null);
        self::assertSame($owner?->id, $p['uid'] ?? null, 'uid is kept');
        self::assertTrue($p['pending'] ?? null, 'pending is kept');

        // A new player created by the admin gets neither field.
        $this->write('set', 'players/p2', ['nick' => 'Pepa', 'avatar' => 2, 'uid' => 'u_hacker', 'pending' => true]);
        $this->assertOk();
        $p2 = $this->docs()->get('players', 'p2');
        self::assertNotNull($p2);
        self::assertArrayNotHasKey('uid', $p2);
        self::assertArrayNotHasKey('pending', $p2);
    }

    public function testAdminNickMustBeUnique(): void
    {
        $this->createPlayer('p1', 'Honza', withAccount: false);
        $this->actAs($this->createAdmin());

        $this->write('set', 'players/p2', ['nick' => 'HONZA', 'avatar' => 2]);
        $this->assertDenied();
    }

    public function testDeletingPlayerUnlinksAccount(): void
    {
        $user = $this->createPlayer('p1', 'Honza');
        self::assertNotNull($user);
        $this->actAs($this->createAdmin());

        $this->write('delete', 'players/p1');
        $this->assertOk();

        self::assertNull($this->docs()->get('players', 'p1'));
        self::assertNull($this->users()->findByPlayer('p1'));
        $reloaded = $this->users()->find($user->id);
        self::assertNotNull($reloaded, 'the account itself stays');
        self::assertNull($reloaded->playerId);
    }
}
