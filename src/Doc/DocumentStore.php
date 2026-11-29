<?php

declare(strict_types=1);

namespace App\Doc;

use Doctrine\DBAL\Connection;

/**
 * JSON document store with a global, gap-free-in-commit-order revision.
 *
 * Every write takes a transaction-scoped advisory lock before drawing the next revision, so
 * revisions become visible in commit order: a reader that has seen rev N can never later
 * miss a write with rev < N. Deletes are tombstones so pollers learn about them.
 */
final readonly class DocumentStore
{
    private const int WRITE_LOCK = 7_331_001;

    public function __construct(private Connection $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function get(string $collection, string $id): ?array
    {
        $raw = $this->db->fetchOne(
            'SELECT data FROM document WHERE collection = ? AND id = ? AND NOT deleted',
            [$collection, $id],
        );

        return false === $raw || null === $raw ? null : self::decode((string) $raw);
    }

    /** @return array<string, array<string, mixed>> id => data */
    public function all(string $collection): array
    {
        $out = [];
        foreach ($this->db->fetchAllAssociative('SELECT id, data FROM document WHERE collection = ? AND NOT deleted ORDER BY id', [$collection]) as $row) {
            $out[(string) $row['id']] = self::decode((string) $row['data']);
        }

        return $out;
    }

    /**
     * Run $fn inside the serialized write transaction. $fn receives this store.
     *
     * @template T
     *
     * @param callable(self): T $fn
     *
     * @return T
     */
    public function transactional(callable $fn): mixed
    {
        return $this->db->transactional(function () use ($fn) {
            $this->db->executeStatement('SELECT pg_advisory_xact_lock(?)', [self::WRITE_LOCK]);

            return $fn($this);
        });
    }

    /** @param array<string, mixed> $data */
    public function put(string $collection, string $id, array $data): int
    {
        Schema::validate($collection, $id, $data); // last line of defence: nothing invalid is ever stored
        $rev = $this->nextRev();
        $this->db->executeStatement(
            <<<'SQL'
                INSERT INTO document (collection, id, data, rev, deleted, updated_at)
                VALUES (?, ?, ?, ?, FALSE, now())
                ON CONFLICT (collection, id) DO UPDATE
                    SET data = EXCLUDED.data, rev = EXCLUDED.rev, deleted = FALSE, updated_at = now()
                SQL,
            [$collection, $id, self::encode($data), $rev],
        );

        return $rev;
    }

    public function delete(string $collection, string $id): int
    {
        $rev = $this->nextRev();
        $this->db->executeStatement(
            'UPDATE document SET data = NULL, deleted = TRUE, rev = ?, updated_at = now() WHERE collection = ? AND id = ?',
            [$rev, $collection, $id],
        );

        return $rev;
    }

    public function currentRev(): int
    {
        return (int) $this->db->fetchOne('SELECT COALESCE(MAX(rev), 0) FROM document');
    }

    /**
     * @return list<array{c: string, id: string, data: array<string, mixed>|null, rev: int}>
     */
    public function changedSince(int $rev): array
    {
        $sql = 0 === $rev
            ? 'SELECT collection, id, data, rev FROM document WHERE NOT deleted ORDER BY rev'
            : 'SELECT collection, id, data, rev FROM document WHERE rev > ? ORDER BY rev';
        $out = [];
        foreach ($this->db->fetchAllAssociative($sql, 0 === $rev ? [] : [$rev]) as $row) {
            $out[] = [
                'c' => (string) $row['collection'],
                'id' => (string) $row['id'],
                'data' => null === $row['data'] ? null : self::decode((string) $row['data']),
                'rev' => (int) $row['rev'],
            ];
        }

        return $out;
    }

    private function nextRev(): int
    {
        return (int) $this->db->fetchOne("SELECT nextval('document_rev_seq')");
    }

    /** @param array<string, mixed> $data */
    private static function encode(array $data): string
    {
        return Json::encodeDoc($data);
    }

    /** @return array<string, mixed> */
    private static function decode(string $json): array
    {
        return JsonObject::toArray(Json::decode($json));
    }
}
