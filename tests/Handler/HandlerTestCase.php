<?php

declare(strict_types=1);

namespace App\Tests\Handler;

use App\Auth\User;
use App\Auth\UserRepository;
use App\Bus\Command;
use App\Bus\CommandBus;
use App\Bus\Payload;
use App\Doc\AccessDenied;
use App\Doc\DocumentStore;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Runs commands through the real command bus (transaction middleware included) against the test
 * database; every test is rolled back (DAMA). Use as() to choose the actor.
 */
abstract class HandlerTestCase extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
    }

    protected function docs(): DocumentStore
    {
        return self::getContainer()->get(DocumentStore::class);
    }

    protected function users(): UserRepository
    {
        return self::getContainer()->get(UserRepository::class);
    }

    protected function clock(): MockClock
    {
        $clock = self::getContainer()->get(ClockInterface::class);
        \assert($clock instanceof MockClock);

        return $clock;
    }

    protected function nowMs(): int
    {
        return (int) $this->clock()->now()->format('Uv');
    }

    /**
     * Dispatches a command (built from a payload, like the API does) as the current actor.
     *
     * @param array<string, mixed> $payload
     */
    protected function exec(string $class, array $payload = []): mixed
    {
        \assert(is_subclass_of($class, Command::class));

        return self::getContainer()->get(CommandBus::class)->dispatch($class::fromPayload(Payload::from($payload)));
    }

    /**
     * Asserts the command is refused; optionally that the message contains $message.
     *
     * @param array<string, mixed> $payload
     */
    protected function denied(string $class, array $payload = [], ?string $message = null): void
    {
        try {
            $this->exec($class, $payload);
            self::fail("{$class} should have been refused.");
        } catch (AccessDenied $e) {
            if (null !== $message) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    protected function as(?User $user): void
    {
        self::getContainer()->get(TokenStorageInterface::class)->setToken(
            null === $user ? null : new UsernamePasswordToken($user, 'main', $user->getRoles()),
        );
    }

    protected function admin(): User
    {
        return $this->users()->findByEmail('admin@example.com') ?? $this->user('admin@example.com', ['ROLE_ADMIN']);
    }

    /** @param list<string> $roles */
    protected function user(string $email, array $roles = [], ?string $playerId = null): User
    {
        $user = new User(UserRepository::newId(), $email, '', $roles, $playerId);
        $user->setPassword(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'secret-pass-1'));
        $this->users()->save($user);

        return $user;
    }

    /** An approved player, with an account unless $account is false. */
    protected function player(string $id, ?string $nick = null, bool $account = true, bool $pending = false): ?User
    {
        $user = $account ? $this->user($id.'@example.com', [], $id) : null;
        $doc = ['id' => $id, 'nick' => $nick ?? ucfirst($id), 'avatar' => 1, 'hidden' => $pending];
        if (null !== $user) {
            $doc['uid'] = $user->id;
        }
        if ($pending) {
            $doc['pending'] = true;
        }
        $this->docs()->put('players', $id, $doc);

        return $user;
    }

    protected function game(string $id, bool $novinka = false): void
    {
        $this->docs()->put('games', $id, ['id' => $id, 'name' => ucfirst($id), 'bonus' => 'B', 'order' => 1, 'novinka' => $novinka]);
    }

    /**
     * Admin founds a tournament of the given players and games; returns its id.
     *
     * @param list<string> $players
     * @param list<string> $games
     */
    protected function tournament(array $players = ['ali', 'bob', 'cid'], array $games = ['klasika', 'omaha'], int $buyIn = 1000): string
    {
        foreach ($players as $p) {
            if (null === $this->docs()->get('players', $p)) {
                $this->player($p, account: false);
            }
        }
        foreach ($games as $g) {
            if (null === $this->docs()->get('games', $g)) {
                $this->game($g);
            }
        }
        $actor = self::getContainer()->get(TokenStorageInterface::class)->getToken();
        $this->as($this->admin());
        $id = $this->exec(\App\Tournament\CreateTournament::class, [
            'name' => 'Hrozen', 'date' => '2026-11-30', 'gameIds' => $games, 'playerIds' => $players,
            'levelMin' => 15, 'blinds' => '10/20, 20/40, 40/80', 'buyIn' => $buyIn, 'payout' => [null, null, null],
        ])['id'];
        self::getContainer()->get(TokenStorageInterface::class)->setToken($actor);

        return $id;
    }

    /** @return array<string, mixed> */
    protected function doc(string $collection, string $id): array
    {
        return $this->docs()->get($collection, $id) ?? self::fail("{$collection}/{$id} does not exist");
    }
}
