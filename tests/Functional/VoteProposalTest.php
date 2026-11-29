<?php

declare(strict_types=1);

namespace App\Tests\Functional;

final class VoteProposalTest extends ApiTestCase
{
    public function testVotesOnlyForOwnPlayer(): void
    {
        $user = $this->createPlayer('p1', 'Honza');
        $this->createPlayer('p2', 'Pepa');
        $this->createPlayer('p3', 'Franta');
        $this->putDoc('proposals', 'x1', ['id' => 'x1', 'name' => 'Hra']);
        $this->actAs($user);

        $this->write('set', 'votes/p1', ['pid' => 'p2', 'v' => ['x1' => 0]]);
        $this->assertOk();
        self::assertEquals(['pid' => 'p1', 'v' => ['x1' => 0]], $this->docs()->get('votes', 'p1'), 'pid is stamped by the server (JSONB does not keep key order)');

        $this->write('set', 'votes/p2', ['pid' => 'p2', 'v' => ['x1' => 1]]);
        $this->assertDenied();
        $this->write('merge', 'votes/p1', ['v' => ['x1' => 2]]);
        $this->assertDenied();

        $this->actAs(null);
        $this->write('set', 'votes/p1', ['pid' => 'p1', 'v' => ['x1' => 1]]);
        $this->assertDenied();
    }

    public function testUserWithoutPlayerCannotVoteOrPropose(): void
    {
        $this->actAs($this->createUser('loner@example.com'));

        $this->write('set', 'proposals/x1', ['name' => 'Hra']);
        $this->assertDenied();
    }

    public function testProposalIsStampedByServerAndOwnedByAuthor(): void
    {
        $author = $this->createPlayer('p1', 'Honza');
        $other = $this->createPlayer('p2', 'Pepa');
        $this->createPlayer('p3', 'Franta');
        self::assertNotNull($author);
        $this->actAs($author);

        $this->write('set', 'proposals/x1', ['name' => ' Nová hra ', 'bonus' => 'AA', 'rules' => 'Pravidla', 'by' => 'p2', 'uid' => 'u_fake', 'ts' => 1]);
        $this->assertOk();
        $prop = $this->docs()->get('proposals', 'x1');
        self::assertNotNull($prop);
        self::assertSame('Nová hra', $prop['name']);
        self::assertSame('p1', $prop['by']);
        self::assertSame($author->id, $prop['uid']);
        self::assertGreaterThan(1_700_000_000_000, $prop['ts']);
        $ts = $prop['ts'];

        // Other users cannot edit or delete it.
        $this->actAs($other);
        $this->write('merge', 'proposals/x1', ['name' => 'Hacked']);
        $this->assertDenied();
        $this->write('delete', 'proposals/x1');
        $this->assertDenied();

        // The author edits it; by/uid/ts stay.
        $this->actAs($author);
        $this->write('merge', 'proposals/x1', ['rules' => 'Nová pravidla']);
        $this->assertOk();
        $prop = $this->docs()->get('proposals', 'x1');
        self::assertSame(['Nová hra', 'Nová pravidla', 'p1', $ts], [$prop['name'] ?? null, $prop['rules'] ?? null, $prop['by'] ?? null, $prop['ts'] ?? null]);

        $this->write('set', 'proposals/x2', ['name' => '']);
        $this->assertDenied();

        // An admin can delete any proposal.
        $this->actAs($this->createAdmin());
        $this->write('delete', 'proposals/x1');
        $this->assertOk();
        self::assertNull($this->docs()->get('proposals', 'x1'));
    }
}
