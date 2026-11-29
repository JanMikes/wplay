<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Auth\User;
use App\Auth\UserRepository;
use App\Doc\DocumentStore;
use App\Doc\Json;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * HTTP tests against the real kernel and the `wplay_test` database.
 * dama/doctrine-test-bundle rolls every test back (revision sequence values are not rolled back,
 * so tests never assert absolute revisions).
 */
abstract class ApiTestCase extends WebTestCase
{
    protected const string PASSWORD = 'secret-pass-1';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        self::assertSame('test', self::getContainer()->getParameter('kernel.environment'));
    }

    protected function docs(): DocumentStore
    {
        return self::getContainer()->get(DocumentStore::class);
    }

    protected function users(): UserRepository
    {
        return self::getContainer()->get(UserRepository::class);
    }

    /** @param array<string, mixed> $data */
    protected function putDoc(string $collection, string $id, array $data): int
    {
        return $this->docs()->put($collection, $id, $data);
    }

    /** Creates a player document (approved unless stated otherwise) and optionally an account linked to it. */
    protected function createPlayer(string $id, string $nick, bool $withAccount = true, bool $pending = false, ?string $email = null): ?User
    {
        $user = $withAccount ? $this->createUser($email ?? $id.'@example.com', [], $id) : null;
        $doc = ['id' => $id, 'nick' => $nick, 'avatar' => 1, 'hidden' => $pending, 'uid' => $user?->id];
        if ($pending) {
            $doc['pending'] = true;
        }
        $this->putDoc('players', $id, $doc);

        return $user;
    }

    /** @param list<string> $roles */
    protected function createUser(string $email, array $roles = [], ?string $playerId = null, string $password = self::PASSWORD): User
    {
        $user = new User(UserRepository::newId(), $email, '', $roles, $playerId);
        $user->setPassword(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $password));
        $this->users()->save($user);

        return $user;
    }

    protected function createAdmin(): User
    {
        return $this->createUser('admin@example.com', ['ROLE_ADMIN']);
    }

    /** Switches the browser to $user (or to anonymous) without going through the login endpoint. */
    protected function actAs(?User $user): void
    {
        $this->client->getCookieJar()->clear();
        if (null !== $user) {
            $this->client->loginUser($this->users()->find($user->id) ?? throw new \LogicException('No such user'));
        }
    }

    /**
     * Sends a JSON API request with the CSRF header. $body is raw JSON or a value to encode.
     *
     * @return array<string, mixed>
     */
    protected function api(string $method, string $uri, mixed $body = null, bool $withHeader = true): array
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($withHeader) {
            $server['HTTP_X_REQUESTED_WITH'] = 'wplay';
        }
        $content = null === $body ? null : (\is_string($body) ? $body : Json::encode($body));
        $this->client->request($method, $uri, server: $server, content: $content);

        $raw = (string) $this->client->getResponse()->getContent();
        $decoded = json_decode($raw, true);

        return \is_array($decoded) ? $decoded : [];
    }

    /**
     * POST /api/doc. $data is raw JSON (keeps `{}` exact) or a PHP value.
     *
     * @return array<string, mixed>
     */
    protected function write(string $op, string $path, mixed $data = null): array
    {
        $dataJson = null === $data ? '{}' : (\is_string($data) ? $data : Json::encode($data));

        return $this->api('POST', '/api/doc', \sprintf('{"op":%s,"path":%s,"data":%s}', Json::encode($op), Json::encode($path), $dataJson));
    }

    /** @return array<string, mixed> */
    protected function state(int $since = 0): array
    {
        $this->client->request('GET', '/api/state?since='.$since);
        self::assertResponseIsSuccessful();

        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $state
     *
     * @return array<string, mixed>|null data of the document in the state payload (null when absent or a tombstone)
     */
    protected static function docIn(array $state, string $collection, string $id): ?array
    {
        foreach ($state['docs'] as $d) {
            if ($d['c'] === $collection && $d['id'] === $id) {
                return $d['data'];
            }
        }

        return null;
    }

    /** @param array<string, mixed> $state */
    protected static function hasDoc(array $state, string $collection, string $id): bool
    {
        foreach ($state['docs'] as $d) {
            if ($d['c'] === $collection && $d['id'] === $id) {
                return true;
            }
        }

        return false;
    }

    protected function assertDenied(): void
    {
        self::assertResponseStatusCodeSame(403);
        $body = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($body);
        self::assertSame('invalid_argument', $body['code'] ?? null);
    }

    protected function assertOk(): void
    {
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
    }
}
