<?php

declare(strict_types=1);

namespace App\Auth;

use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

final readonly class UserRepository
{
    public function __construct(private Connection $db)
    {
    }

    public function find(string $id): ?User
    {
        return $this->hydrate($this->db->fetchAssociative('SELECT * FROM app_user WHERE id = ?', [$id]));
    }

    public function findByEmail(string $email): ?User
    {
        return $this->hydrate($this->db->fetchAssociative('SELECT * FROM app_user WHERE lower(email) = lower(?)', [trim($email)]));
    }

    public function findByPlayer(string $playerId): ?User
    {
        return $this->hydrate($this->db->fetchAssociative('SELECT * FROM app_user WHERE player_id = ?', [$playerId]));
    }

    /** @return list<User> */
    public function all(): array
    {
        $out = [];
        foreach ($this->db->fetchAllAssociative('SELECT * FROM app_user ORDER BY created_at') as $row) {
            $out[] = $this->hydrate($row) ?? throw new \LogicException();
        }

        return $out;
    }

    public static function newId(): string
    {
        return 'u_'.str_replace('-', '', Uuid::v7()->toRfc4122());
    }

    public function save(User $user): void
    {
        $this->db->executeStatement(
            <<<'SQL'
                INSERT INTO app_user (id, email, password, roles, player_id) VALUES (?, ?, ?, ?, ?)
                ON CONFLICT (id) DO UPDATE SET email = EXCLUDED.email, password = EXCLUDED.password,
                    roles = EXCLUDED.roles, player_id = EXCLUDED.player_id
                SQL,
            [$user->id, $user->email, $user->getPassword(), json_encode($user->storedRoles(), \JSON_THROW_ON_ERROR), $user->playerId],
        );
    }

    public function delete(string $id): void
    {
        $this->db->executeStatement('DELETE FROM app_user WHERE id = ?', [$id]);
    }

    public function unlinkPlayer(string $playerId): void
    {
        $this->db->executeStatement('UPDATE app_user SET player_id = NULL WHERE player_id = ?', [$playerId]);
    }

    public function emailTaken(string $email, ?string $exceptUserId = null): bool
    {
        $u = $this->findByEmail($email);

        return null !== $u && $u->id !== $exceptUserId;
    }

    /** @param array<string, mixed>|false $row */
    private function hydrate(array|false $row): ?User
    {
        if (false === $row) {
            return null;
        }
        $roles = json_decode((string) $row['roles'], true, 8, \JSON_THROW_ON_ERROR);

        return new User(
            (string) $row['id'],
            null === $row['email'] ? null : (string) $row['email'],
            (string) $row['password'],
            \is_array($roles) ? array_values(array_map('strval', $roles)) : [],
            null === $row['player_id'] ? null : (string) $row['player_id'],
        );
    }
}
