<?php

declare(strict_types=1);

namespace App\Tests\Functional;

final class ClaimTest extends ApiTestCase
{
    private function issueLink(string $playerId): string
    {
        $res = $this->api('POST', '/api/admin/claim-link', ['playerId' => $playerId]);
        $this->assertOk();
        self::assertMatchesRegularExpression('~^https://wplay\.test/#claim-[A-Za-z0-9_-]{32}$~', (string) $res['url']);

        return substr((string) $res['url'], \strlen('https://wplay.test/#claim-'));
    }

    /** @return array<string, mixed> */
    private function claim(string $token, string $email, string $password = self::PASSWORD): array
    {
        $this->client->getCookieJar()->clear();

        return $this->api('POST', '/api/auth/claim', ['token' => $token, 'email' => $email, 'password' => $password]);
    }

    private function login(string $login, string $password): int
    {
        $this->client->getCookieJar()->clear();
        $this->api('POST', '/api/auth/login', ['login' => $login, 'password' => $password]);

        return $this->client->getResponse()->getStatusCode();
    }

    public function testOnlyAdminIssuesLinks(): void
    {
        $this->createPlayer('p1', 'Honza', withAccount: false);
        $this->api('POST', '/api/admin/claim-link', ['playerId' => 'p1']);
        $this->assertDenied();

        $this->actAs($this->createPlayer('p2', 'Pepa'));
        $this->api('POST', '/api/admin/claim-link', ['playerId' => 'p1']);
        $this->assertDenied();

        $this->actAs($this->createAdmin());
        $this->api('POST', '/api/admin/claim-link', ['playerId' => 'nobody']);
        $this->assertDenied();
    }

    public function testClaimCreatesAccountAndLinksPlayer(): void
    {
        $this->createPlayer('p1', 'Honza', withAccount: false);
        $this->actAs($this->createAdmin());
        $token = $this->issueLink('p1');

        $this->actAs(null);
        $peek = $this->api('GET', '/api/auth/claim/'.$token);
        $this->assertOk();
        self::assertSame(['player' => ['id' => 'p1', 'nick' => 'Honza', 'avatar' => 1], 'email' => null], $peek);

        $res = $this->claim($token, 'honza@example.com');
        $this->assertOk();
        $user = $this->users()->findByPlayer('p1');
        self::assertNotNull($user);
        self::assertSame($res['id'], $user->id);
        self::assertSame('honza@example.com', $user->email);
        self::assertSame($user->id, $this->docs()->get('players', 'p1')['uid'] ?? null);

        // Signed in right away.
        self::assertSame('p1', $this->state()['me']['playerId'] ?? null);

        // The token is single-use.
        $this->api('GET', '/api/auth/claim/'.$token);
        $this->assertDenied();
        $this->claim($token, 'other@example.com');
        $this->assertDenied();
        self::assertNull($this->users()->findByEmail('other@example.com'));
    }

    public function testNewLinkInvalidatesThePreviousOne(): void
    {
        $this->createPlayer('p1', 'Honza', withAccount: false);
        $this->actAs($this->createAdmin());
        $first = $this->issueLink('p1');
        $second = $this->issueLink('p1');

        $this->actAs(null);
        $this->api('GET', '/api/auth/claim/'.$first);
        $this->assertDenied();
        $this->claim($first, 'honza@example.com');
        $this->assertDenied();

        $this->api('GET', '/api/auth/claim/'.$second);
        $this->assertOk();
    }

    public function testClaimOnLinkedPlayerResetsThatAccountsPassword(): void
    {
        $existing = $this->createPlayer('p1', 'Honza', email: 'honza@example.com');
        self::assertNotNull($existing);
        $this->actAs($this->createAdmin());
        $token = $this->issueLink('p1');

        $this->actAs(null);
        self::assertSame('honza@example.com', $this->api('GET', '/api/auth/claim/'.$token)['email']);

        $res = $this->claim($token, 'honza.new@example.com', 'brand-new-pass');
        $this->assertOk();
        self::assertSame($existing->id, $res['id'], 'the same account is reused');
        self::assertCount(1, array_filter($this->users()->all(), static fn ($u) => 'p1' === $u->playerId));
        self::assertSame('honza.new@example.com', $this->users()->find($existing->id)?->email);

        self::assertSame(401, $this->login('honza.new@example.com', self::PASSWORD));
        self::assertSame(200, $this->login('honza.new@example.com', 'brand-new-pass'));
    }

    public function testClaimCannotTakeAnotherAccountsEmail(): void
    {
        $this->createPlayer('p2', 'Pepa', email: 'pepa@example.com');
        $this->createPlayer('p1', 'Honza', withAccount: false);
        $this->actAs($this->createAdmin());
        $token = $this->issueLink('p1');

        $this->claim($token, 'PEPA@example.com');
        $this->assertDenied();
        self::assertNull($this->users()->findByPlayer('p1'));

        // The failed attempt did not consume the token.
        $this->api('GET', '/api/auth/claim/'.$token);
        $this->assertOk();
    }
}
