<?php

declare(strict_types=1);

namespace App\Tests\Functional;

final class LoginTest extends ApiTestCase
{
    private function login(string $login, string $password): void
    {
        $this->client->getCookieJar()->clear();
        $this->api('POST', '/api/auth/login', ['login' => $login, 'password' => $password]);
    }

    public function testLoginByNicknameCaseInsensitive(): void
    {
        $user = $this->createPlayer('p1', 'Honza');
        self::assertNotNull($user);

        $this->login('hONZA', self::PASSWORD);
        $this->assertOk();
        self::assertSame($user->id, $this->state()['me']['id'] ?? null);
    }

    public function testLoginByEmail(): void
    {
        $user = $this->createPlayer('p1', 'Honza', email: 'honza@example.com');
        self::assertNotNull($user);

        $this->login('Honza@Example.com', self::PASSWORD);
        $this->assertOk();
        self::assertSame($user->id, $this->state()['me']['id'] ?? null);
    }

    public function testWrongPasswordOrUnknownUserIs401(): void
    {
        $this->createPlayer('p1', 'Honza');

        $this->login('Honza', 'wrong-password');
        self::assertResponseStatusCodeSame(401);
        self::assertSame('invalid_argument', json_decode((string) $this->client->getResponse()->getContent(), true)['code'] ?? null);

        $this->login('Nikdo', self::PASSWORD);
        self::assertResponseStatusCodeSame(401);

        self::assertNull($this->state()['me']);
    }

    public function testLoginNeedsApiHeader(): void
    {
        $this->createPlayer('p1', 'Honza');
        $this->api('POST', '/api/auth/login', ['login' => 'Honza', 'password' => self::PASSWORD], withHeader: false);
        $this->assertDenied();
    }

    public function testLogout(): void
    {
        $this->createPlayer('p1', 'Honza');
        $this->login('Honza', self::PASSWORD);
        $this->assertOk();

        $this->api('POST', '/api/auth/logout');
        self::assertLessThan(400, $this->client->getResponse()->getStatusCode());
        self::assertNull($this->state()['me']);
    }

    public function testChangePasswordKeepsTheSessionAndRetiresTheOldPassword(): void
    {
        $this->createPlayer('ali', 'Ali', email: 'ali@example.com');
        $this->api('POST', '/api/auth/login', ['login' => 'Ali', 'password' => self::PASSWORD]);
        self::assertResponseIsSuccessful();

        $this->api('POST', '/api/auth/password', ['currentPassword' => self::PASSWORD, 'newPassword' => 'changed-pass-1']);
        $this->assertOk();
        self::assertNotNull($this->state()['me'], 'still signed in after the change');

        $this->client->getCookieJar()->clear();
        $this->api('POST', '/api/auth/login', ['login' => 'Ali', 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(401);
        $this->api('POST', '/api/auth/login', ['login' => 'ali@example.com', 'password' => 'changed-pass-1']);
        self::assertResponseIsSuccessful();
    }
}
