<?php

declare(strict_types=1);

namespace App\Auth;

use Doctrine\DBAL\Connection;

/** One-time links that let a person take over (or reset the password of) a player profile. */
final readonly class ClaimTokens
{
    public const string TTL = '+14 days';

    public function __construct(private Connection $db)
    {
    }

    public function issue(string $playerId, ?string $createdBy, bool $invalidateOthers = true): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        // An admin-issued link invalidates older unused links for the same player; expired ones are pruned.
        $this->db->executeStatement('DELETE FROM claim_token WHERE expires_at < now() - interval \'30 days\'');
        if ($invalidateOthers) {
            $this->db->executeStatement('DELETE FROM claim_token WHERE player_id = ? AND used_at IS NULL', [$playerId]);
        }
        $this->db->insert('claim_token', [
            'token_hash' => hash('sha256', $token),
            'player_id' => $playerId,
            'created_by' => $createdBy,
            'expires_at' => (new \DateTimeImmutable(self::TTL))->format(\DATE_ATOM),
        ]);

        return $token;
    }

    /** Returns the player id for a valid, unused, unexpired token (does not consume it). */
    public function peek(string $token): ?string
    {
        $id = $this->db->fetchOne(
            'SELECT player_id FROM claim_token WHERE token_hash = ? AND used_at IS NULL AND expires_at > now()',
            [hash('sha256', $token)],
        );

        return false === $id ? null : (string) $id;
    }

    public function consume(string $token): ?string
    {
        $id = $this->db->fetchOne(
            'UPDATE claim_token SET used_at = now() WHERE token_hash = ? AND used_at IS NULL AND expires_at > now() RETURNING player_id',
            [hash('sha256', $token)],
        );

        return false === $id ? null : (string) $id;
    }
}
