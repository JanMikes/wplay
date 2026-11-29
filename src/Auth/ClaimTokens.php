<?php

declare(strict_types=1);

namespace App\Auth;

use Doctrine\DBAL\Connection;

/**
 * One-time, 14-day links stored as SHA-256 only. A token targets either a PLAYER (admin-issued
 * "claim this profile" link) or a USER (self-service password reset — also for accounts without
 * a player, e.g. an admin).
 */
final readonly class ClaimTokens
{
    public const string TTL = '+14 days';

    public function __construct(private Connection $db)
    {
    }

    /** A new admin link invalidates older unused links for the same player. */
    public function issueForPlayer(string $playerId, ?string $createdBy): string
    {
        $this->revokeForPlayer($playerId);

        return $this->insert(['player_id' => $playerId, 'created_by' => $createdBy]);
    }

    public function issueForUser(string $userId): string
    {
        return $this->insert(['user_id' => $userId]);
    }

    /** @return array{playerId: ?string, userId: ?string}|null for a valid, unused, unexpired token (not consumed) */
    public function peek(string $token): ?array
    {
        $row = $this->db->fetchAssociative(
            'SELECT player_id, user_id FROM claim_token WHERE token_hash = ? AND used_at IS NULL AND expires_at > now()',
            [hash('sha256', $token)],
        );

        return false === $row ? null : [
            'playerId' => null === $row['player_id'] ? null : (string) $row['player_id'],
            'userId' => null === $row['user_id'] ? null : (string) $row['user_id'],
        ];
    }

    public function consume(string $token): void
    {
        $this->db->executeStatement('UPDATE claim_token SET used_at = now() WHERE token_hash = ?', [hash('sha256', $token)]);
    }

    public function revokeForPlayer(string $playerId): void
    {
        $this->db->executeStatement('DELETE FROM claim_token WHERE player_id = ? AND used_at IS NULL', [$playerId]);
    }

    public function revokeForUser(string $userId): void
    {
        $this->db->executeStatement('DELETE FROM claim_token WHERE user_id = ? AND used_at IS NULL', [$userId]);
    }

    /** @param array<string, string|null> $target */
    private function insert(array $target): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        $this->db->executeStatement("DELETE FROM claim_token WHERE expires_at < now() - interval '30 days'");
        $this->db->insert('claim_token', $target + [
            'token_hash' => hash('sha256', $token),
            'expires_at' => (new \DateTimeImmutable(self::TTL))->format(\DATE_ATOM),
        ]);

        return $token;
    }
}
