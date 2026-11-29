<?php

declare(strict_types=1);

namespace App\Tests\Functional;

final class PlayerProfileTest extends ApiTestCase
{
    public function testUserEditsOwnNickAndAvatar(): void
    {
        $this->actAs($this->createPlayer('p1', 'Honza'));

        $this->write('merge', 'players/p1', ['nick' => 'Honzík', 'avatar' => 7]);
        $this->assertOk();

        $p = $this->docs()->get('players', 'p1');
        self::assertSame('Honzík', $p['nick'] ?? null);
        self::assertSame(7, $p['avatar'] ?? null);
        self::assertFalse($p['hidden'] ?? null, 'other fields are kept');
    }

    public function testUserCannotEditOtherFieldsOrPlayers(): void
    {
        $user = $this->createPlayer('p1', 'Honza');
        $this->createPlayer('p2', 'Pepa');
        $this->actAs($user);

        foreach ([['hidden' => true], ['uid' => 'u_x'], ['pending' => false], ['color' => 3], ['id' => 'p2']] as $data) {
            $this->write('merge', 'players/p1', $data);
            $this->assertDenied();
        }
        $this->write('merge', 'players/p2', ['nick' => 'Hacked']);
        $this->assertDenied();
        $this->write('delete', 'players/p1');
        $this->assertDenied();
        $this->write('set', 'players/p3', ['nick' => 'Novy', 'avatar' => 1]);
        $this->assertDenied();

        self::assertSame('Pepa', $this->docs()->get('players', 'p2')['nick'] ?? null);
        self::assertSame('Honza', $this->docs()->get('players', 'p1')['nick'] ?? null);
    }

    public function testNickUniquenessIsCaseInsensitive(): void
    {
        $user = $this->createPlayer('p1', 'Honza');
        $this->createPlayer('p2', 'Pepa', withAccount: false);
        $this->actAs($user);

        $this->write('merge', 'players/p1', ['nick' => 'PEPA']);
        $this->assertDenied();
        $this->write('merge', 'players/p1', ['nick' => '  ']);
        $this->assertDenied();
        $this->write('merge', 'players/p1', ['avatar' => 20]);
        $this->assertDenied();

        // Changing only the case of the own nick is fine.
        $this->write('merge', 'players/p1', ['nick' => 'HONZA']);
        $this->assertOk();
    }
}
