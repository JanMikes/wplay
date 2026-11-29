<?php

declare(strict_types=1);

namespace App\Tests\Functional;

final class RegistrationTest extends ApiTestCase
{
    /** @return array<string, mixed> */
    private function register(string $nick = 'Nováček', string $email = 'new@example.com'): array
    {
        return $this->api('POST', '/api/auth/register', ['email' => $email, 'password' => self::PASSWORD, 'nick' => $nick, 'avatar' => 4]);
    }

    public function testRegisterCreatesPendingHiddenPlayerVisibleOnlyToSelfAndAdmin(): void
    {
        $res = $this->register();
        $this->assertOk();
        $user = $this->users()->find((string) $res['id']);
        self::assertNotNull($user);
        self::assertNotNull($user->playerId);
        $playerId = $user->playerId;

        $player = $this->docs()->get('players', $playerId);
        self::assertEquals(['id' => $playerId, 'nick' => 'Nováček', 'avatar' => 4, 'uid' => $user->id, 'hidden' => true, 'pending' => true], $player);

        // The new user is signed in and sees the own pending player.
        $self = $this->state();
        self::assertSame($user->id, $self['me']['id']);
        self::assertSame($playerId, $self['me']['playerId']);
        self::assertSame('Nováček', self::docIn($self, 'players', $playerId)['nick'] ?? null);

        $this->actAs(null);
        self::assertFalse(self::hasDoc($this->state(), 'players', $playerId), 'anonymous does not see pending players');

        $other = $this->createPlayer('p9', 'Other');
        $this->actAs($other);
        self::assertFalse(self::hasDoc($this->state(), 'players', $playerId), 'other users do not see pending players');

        $admin = $this->createAdmin();
        $this->actAs($admin);
        $adminState = $this->state();
        self::assertTrue(self::docIn($adminState, 'players', $playerId)['pending'] ?? false);
        self::assertSame('new@example.com', $adminState['me']['emails'][$playerId] ?? null);
    }

    public function testRegisterValidation(): void
    {
        $this->createPlayer('p1', 'Honza', email: 'honza@example.com');

        $this->register(nick: 'honza');
        $this->assertDenied();
        $this->register(email: 'HONZA@example.com', nick: 'Jiny');
        $this->assertDenied();
        $this->register(email: 'not-an-email', nick: 'Jiny');
        $this->assertDenied();
        $this->api('POST', '/api/auth/register', ['email' => 'a@example.com', 'password' => 'short', 'nick' => 'Jiny', 'avatar' => 1]);
        $this->assertDenied();
        $this->api('POST', '/api/auth/register', ['email' => 'a@example.com', 'password' => self::PASSWORD, 'nick' => 'Jiny', 'avatar' => 99]);
        self::assertResponseStatusCodeSame(400, 'an out-of-range avatar is a malformed payload');
        $this->api('POST', '/api/auth/register', ['email' => 'a@example.com', 'password' => self::PASSWORD, 'nick' => 'a@b', 'avatar' => 1]);
        $this->assertDenied();

        self::assertCount(1, $this->users()->all());
    }

    public function testPendingUserCannotVoteOrProposeUntilApproved(): void
    {
        $this->putDoc('proposals', 'x1', ['id' => 'x1', 'name' => 'Hra', 'by' => null, 'uid' => null]);
        $res = $this->register();
        $user = $this->users()->find((string) $res['id']);
        self::assertNotNull($user);
        $pid = (string) $user->playerId;

        $this->command('CastVote', ['gameId' => 'x1', 'value' => 1]);
        $this->assertDenied();
        $this->command('SaveProposal', ['name' => 'Moje hra']);
        $this->assertDenied();

        // Approval needs an admin.
        $this->command('ApprovePlayer', ['playerId' => $pid]);
        $this->assertDenied();

        $this->actAs($this->createAdmin());
        $this->command('ApprovePlayer', ['playerId' => $pid]);
        $this->assertOk();

        $player = $this->docs()->get('players', $pid);
        self::assertNotNull($player);
        self::assertArrayNotHasKey('pending', $player);
        self::assertFalse($player['hidden']);

        $this->actAs(null);
        self::assertSame('Nováček', self::docIn($this->state(), 'players', $pid)['nick'] ?? null);

        $this->actAs($user);
        $this->command('CastVote', ['gameId' => 'x1', 'value' => 1]);
        $this->assertOk();
        $this->command('SaveProposal', ['name' => 'Moje hra']);
        $this->assertOk();
    }

    public function testApproveUnknownPlayerIsDenied(): void
    {
        $this->actAs($this->createAdmin());
        $this->command('ApprovePlayer', ['playerId' => 'nobody']);
        $this->assertDenied();
    }
}
