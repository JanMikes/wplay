<?php

declare(strict_types=1);

namespace App\Doc;

use App\Auth\User;
use App\Auth\UserRepository;

final readonly class DocWriter
{
    public function __construct(
        private DocumentStore $docs,
        private AccessPolicy $policy,
        private GamePromoter $promoter,
        private UserRepository $users,
    ) {
    }

    /**
     * @param 'set'|'merge'|'delete' $op
     * @param array<string, mixed>   $data
     *
     * @return array{rev: int, data: array<string, mixed>|null}
     */
    public function write(string $op, string $rawPath, array $data, ?User $user): array
    {
        $path = DocPath::parse($rawPath);

        return $this->docs->transactional(function (DocumentStore $docs) use ($op, $path, $data, $user) {
            $existing = $docs->get($path->collection, $path->id);
            $next = $this->policy->authorize($op, $path, $existing, $data, $user);

            if ('delete' === $op) {
                $rev = null === $existing ? $docs->currentRev() : $docs->delete($path->collection, $path->id);
                if ('players' === $path->collection) {
                    $this->users->unlinkPlayer($path->id);
                }
                $stored = null;
            } else {
                $rev = $docs->put($path->collection, $path->id, $next);
                $stored = $next;
            }

            if (\in_array($path->collection, ['votes', 'proposals', 'players'], true)) {
                $this->promoter->promote($docs);
                $rev = max($rev, $docs->currentRev());
            }

            return ['rev' => $rev, 'data' => $stored];
        });
    }
}
