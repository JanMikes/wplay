<?php

declare(strict_types=1);

namespace App\Doc;

use App\Auth\User;

/**
 * Server-side version of the artifact's db rules, tightened for the open internet (docs/PLAN.md §4).
 * Returns the data that may actually be stored (identity fields are stamped by the server).
 */
final readonly class AccessPolicy
{
    private const int MAX_DOC_BYTES = 262_144;
    private const array ADMIN_ONLY = ['tournaments', 'games', 'settings', 'jackpot'];
    public const int MAX_OPEN_PROPOSALS = 5;

    public function __construct(private DocumentStore $docs)
    {
    }

    /**
     * @param 'set'|'merge'|'delete'    $op
     * @param array<string, mixed>|null $existing
     * @param array<string, mixed>      $data
     *
     * @return array<string, mixed> the full document to store (ignored for delete)
     */
    public function authorize(string $op, DocPath $path, ?array $existing, array $data, ?User $user): array
    {
        if (\strlen(Json::encodeDoc($data)) > self::MAX_DOC_BYTES) {
            throw new AccessDenied('Dokument je příliš velký.');
        }
        if (null === $user) {
            throw new AccessDenied('Nejsi přihlášený.');
        }

        $next = match ($op) {
            'delete' => [],
            'set' => $data,
            'merge' => DeepMerge::merge($existing ?? [], $data),
        };

        if ($user->isAdmin()) {
            $next = $this->stampId($path, $next, $op);
            if ('players' === $path->collection && 'delete' !== $op) {
                // Account links and the approval state are server-owned (register/claim/approve endpoints).
                foreach (['uid', 'pending'] as $owned) {
                    unset($next[$owned]);
                    if (null !== $existing && \array_key_exists($owned, $existing)) {
                        $next[$owned] = $existing[$owned];
                    }
                }
                if (isset($next['nick'])) {
                    $next['nick'] = $this->validNick($next['nick'], $path->id);
                }
            }

            return $this->checked($path, $next, $op);
        }
        if (\in_array($path->collection, self::ADMIN_ONLY, true)) {
            throw new AccessDenied('Jen pro správce ligy.');
        }

        $me = $this->approvedPlayer($user);

        return $this->checked($path, match ($path->collection) {
            'players' => null === $me ? throw new AccessDenied('Profil čeká na schválení správcem.') : $this->ownPlayer($op, $path, $existing, $data, $user),
            'votes' => $this->ownVote($op, $path, $next, $me),
            'proposals' => $this->ownProposal($op, $path, $existing, $next, $user, $me),
            default => throw new AccessDenied(),
        }, $op);
    }

    /** @return array<string, mixed>|null the caller's approved (not pending/hidden) player */
    public function approvedPlayer(User $user): ?array
    {
        if (null === $user->playerId) {
            return null;
        }
        $p = $this->docs->get('players', $user->playerId);

        return null === $p || !empty($p['hidden']) || !empty($p['pending']) ? null : $p + ['id' => $user->playerId];
    }

    /**
     * @param array<string, mixed>|null $existing
     * @param array<string, mixed>      $data
     *
     * @return array<string, mixed>
     */
    private function ownPlayer(string $op, DocPath $path, ?array $existing, array $data, User $user): array
    {
        if ('delete' === $op || null === $existing || $user->playerId !== $path->id) {
            throw new AccessDenied('Upravit můžeš jen svůj profil.');
        }
        $allowed = ['id', 'nick', 'avatar'];
        if ([] !== array_diff(array_keys($data), $allowed) || (isset($data['id']) && $data['id'] !== $path->id)) {
            throw new AccessDenied('Upravit můžeš jen přezdívku a avatara.');
        }
        $next = $existing;
        if (\array_key_exists('nick', $data)) {
            $next['nick'] = $this->validNick($data['nick'], $path->id);
        }
        if (\array_key_exists('avatar', $data)) {
            $next['avatar'] = self::validAvatar($data['avatar']);
        }

        return $next;
    }

    /**
     * @param array<string, mixed>      $next
     * @param array<string, mixed>|null $me
     *
     * @return array<string, mixed>
     */
    private function ownVote(string $op, DocPath $path, array $next, ?array $me): array
    {
        if (null === $me || $me['id'] !== $path->id) {
            throw new AccessDenied('Hlasovat můžeš jen za sebe.');
        }
        if ('delete' === $op) {
            return [];
        }
        $votes = [];
        foreach (DeepMerge::toArray($next['v'] ?? []) as $gameId => $v) {
            if (!DocPath::validId((string) $gameId) || !\in_array($v, [0, 1], true)) {
                throw new AccessDenied('Neplatný hlas.');
            }
            $votes[(string) $gameId] = $v;
        }

        return ['pid' => $path->id, 'v' => [] === $votes ? new \stdClass() : $votes];
    }

    /**
     * @param array<string, mixed>|null $existing
     * @param array<string, mixed>      $next
     * @param array<string, mixed>|null $me
     *
     * @return array<string, mixed>
     */
    private function ownProposal(string $op, DocPath $path, ?array $existing, array $next, User $user, ?array $me): array
    {
        if (null === $me) {
            throw new AccessDenied('Navrhovat hry můžou jen schválení hráči.');
        }
        if (null !== $existing && ($existing['uid'] ?? null) !== $user->id) {
            throw new AccessDenied('Tohle není tvůj návrh.');
        }
        if (null === $existing && 'delete' !== $op) {
            $open = \count(array_filter($this->docs->all('proposals'), static fn (array $p) => ($p['uid'] ?? null) === $user->id));
            if ($open >= self::MAX_OPEN_PROPOSALS) {
                throw new AccessDenied('Můžeš mít nejvýš '.self::MAX_OPEN_PROPOSALS.' otevřených návrhů.');
            }
        }
        if ('delete' === $op) {
            return [];
        }
        $name = trim((string) ($next['name'] ?? ''));
        if ('' === $name || mb_strlen($name) > 40) {
            throw new AccessDenied('Název hry: 1–40 znaků.');
        }

        return [
            'id' => $path->id,
            'name' => $name,
            'bonus' => mb_substr(trim((string) ($next['bonus'] ?? '')), 0, 40),
            'rules' => mb_substr((string) ($next['rules'] ?? ''), 0, 8000),
            'by' => $existing['by'] ?? $me['id'],
            'uid' => $user->id,
            'ts' => $existing['ts'] ?? (int) (microtime(true) * 1000),
        ];
    }

    public function validNick(mixed $nick, ?string $exceptPlayerId): string
    {
        $nick = trim(\is_string($nick) ? $nick : '');
        if ('' === $nick || mb_strlen($nick) > 20 || str_contains($nick, '@')) {
            throw new AccessDenied('Přezdívka musí mít 1–20 znaků (bez @).');
        }
        foreach ($this->docs->all('players') as $id => $p) {
            if ($id !== $exceptPlayerId && mb_strtolower((string) ($p['nick'] ?? '')) === mb_strtolower($nick)) {
                throw new AccessDenied('Tahle přezdívka už existuje.');
            }
        }

        return $nick;
    }

    public static function validAvatar(mixed $avatar): int
    {
        if (!\is_int($avatar) || $avatar < 0 || $avatar > 19) {
            throw new AccessDenied('Vyber si avatara.');
        }

        return $avatar;
    }

    /**
     * @param array<string, mixed> $next
     *
     * @return array<string, mixed>
     */
    private function checked(DocPath $path, array $next, string $op): array
    {
        if ('delete' !== $op) {
            Schema::validate($path->collection, $path->id, $next);
        }

        return $next;
    }

    /**
     * @param array<string, mixed> $next
     *
     * @return array<string, mixed>
     */
    private function stampId(DocPath $path, array $next, string $op): array
    {
        if ('delete' !== $op && \in_array($path->collection, ['players', 'tournaments', 'games', 'jackpot', 'proposals', 'settings'], true)) {
            $next['id'] = $path->id;
        }

        return $next;
    }
}
