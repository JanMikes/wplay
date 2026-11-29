<?php

declare(strict_types=1);

namespace App\Tests\Handler;

use App\Auth\User;
use App\Bus\CommandRegistry;
use App\Doc\AccessDenied;
use App\Tournament\StartLiveTable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every command callable over /api/command, run as anonymous / pending / approved regular player
 * with an otherwise VALID payload: admin-only commands are refused for all three, player commands
 * only for anonymous and pending visitors. A new registry command without a row here fails the
 * completeness test, so nobody can add an endpoint without stating who may call it.
 */
final class AuthorizationMatrixTest extends HandlerTestCase
{
    private const string ADMIN = 'admin';
    private const string PLAYER = 'player';

    /** @var array<string, string> command => who may run it */
    private const array WHO = [
        'CreateTournament' => self::ADMIN, 'UpdateTournamentSettings' => self::ADMIN, 'DeleteTournament' => self::ADMIN,
        'StartLiveTable' => self::ADMIN, 'LiveTableAction' => self::ADMIN, 'RecordGameResult' => self::ADMIN,
        'SetBonus' => self::ADMIN, 'FinishTournament' => self::ADMIN, 'PayOutJackpot' => self::ADMIN,
        'DeleteJackpotPayout' => self::ADMIN, 'UpdateJackpotSettings' => self::ADMIN, 'SaveGame' => self::ADMIN,
        'CreatePlayer' => self::ADMIN, 'DeletePlayer' => self::ADMIN, 'RejectRegistration' => self::ADMIN,
        'ApprovePlayer' => self::ADMIN, 'IssueClaimLink' => self::ADMIN,
        'SaveProposal' => self::PLAYER, 'DeleteProposal' => self::PLAYER, 'CastVote' => self::PLAYER,
        'UpdatePlayerProfile' => self::PLAYER,
    ];

    private const array AUTHZ_MESSAGES = ['Nejsi přihlášený', 'Jen pro správce', 'Jen pro schválené', 'Upravit můžeš jen', 'není tvůj'];

    public function testEveryRegistryCommandHasARow(): void
    {
        self::assertEqualsCanonicalizing(array_keys(CommandRegistry::COMMANDS), array_keys(self::WHO));
    }

    /** @return iterable<string, array{string, string}> */
    public static function cases(): iterable
    {
        foreach (array_keys(self::WHO) as $command) {
            foreach (['anonymous', 'pending', 'player'] as $actor) {
                yield "{$command} as {$actor}" => [$command, $actor];
            }
        }
    }

    #[DataProvider('cases')]
    public function testWhoMayRunWhat(string $command, string $actor): void
    {
        [$tournament, $live, $proposal] = $this->world();
        $user = match ($actor) {
            'anonymous' => null,
            'pending' => $this->player('pen', pending: true),
            'player' => $this->users()->findByEmail('ali@example.com'),
            default => throw new \LogicException($actor),
        };
        $this->as($user);
        $payload = $this->payload($command, $tournament, $live, $proposal, $user);

        $allowed = self::PLAYER === self::WHO[$command] && 'player' === $actor;
        if ($allowed) {
            $this->exec(CommandRegistry::COMMANDS[$command], $payload);
            $this->addToAssertionCount(1);

            return;
        }
        try {
            $this->exec(CommandRegistry::COMMANDS[$command], $payload);
            self::fail("{$command} must be refused for {$actor}.");
        } catch (AccessDenied $e) {
            self::assertTrue(
                (bool) array_filter(self::AUTHZ_MESSAGES, static fn (string $m) => str_contains($e->getMessage(), $m)),
                "{$command} as {$actor} was refused, but not by the authorization rule: ".$e->getMessage(),
            );
        }
    }

    /** @return array{string, string, string} a planned tournament, a live one, and ali's proposal */
    private function world(): array
    {
        $this->player('ali');
        $this->player('bob');
        $this->player('cid');
        $this->game('klasika');
        $this->game('omaha');
        $planned = $this->tournament();
        $live = $this->tournament();
        $this->as($this->admin());
        $this->exec(StartLiveTable::class, ['tournamentId' => $live]);
        $this->as($this->users()->findByEmail('ali@example.com'));
        $proposal = $this->exec(\App\Game\SaveProposal::class, ['name' => 'Aliho hra', 'rules' => 'R'])['id'];

        return [$planned, $live, $proposal];
    }

    /** @return array<string, mixed> */
    private function payload(string $command, string $t, string $live, string $proposal, ?User $user): array
    {
        $cell = ['tournamentId' => $t, 'playerId' => 'bob', 'gameId' => 'klasika'];

        return match ($command) {
            'CreateTournament' => ['name' => 'X', 'date' => '2026-12-01', 'gameIds' => ['klasika'], 'playerIds' => ['ali', 'bob'],
                'levelMin' => 15, 'blinds' => '10/20', 'buyIn' => 1000, 'payout' => [null, null, null]],
            'UpdateTournamentSettings' => ['tournamentId' => $t, 'name' => 'Y', 'date' => '', 'levelMin' => 15, 'blinds' => '10/20',
                'buyIn' => null, 'payout' => [null, null, null]],
            'DeleteTournament', 'FinishTournament', 'StartLiveTable' => ['tournamentId' => $t],
            'LiveTableAction' => ['tournamentId' => $live, 'action' => 'toggle'],
            'RecordGameResult' => $cell + ['points' => 1],
            'SetBonus' => $cell + ['bonus' => 1],
            'PayOutJackpot' => ['playerId' => 'bob', 'tournamentId' => $t],
            'DeleteJackpotPayout' => ['payoutId' => 'j1'],
            'UpdateJackpotSettings' => ['fee' => 50, 'start' => 0],
            'SaveGame' => ['name' => 'Nová', 'rules' => 'R'],
            'CreatePlayer' => ['nick' => 'Nový', 'avatar' => 1],
            'DeletePlayer', 'ApprovePlayer', 'IssueClaimLink' => ['playerId' => 'bob'],
            'RejectRegistration' => ['playerId' => 'pen'],
            'SaveProposal' => ['name' => 'Další hra', 'rules' => 'R'],
            'DeleteProposal' => ['proposalId' => $proposal],
            'CastVote' => ['gameId' => $proposal, 'value' => 1],
            // the caller's own player (pending -> pen, anonymous -> ali): ownership is not what is tested for them
            'UpdatePlayerProfile' => ['playerId' => $user->playerId ?? 'ali', 'nick' => 'Přejmenovaný', 'avatar' => 2],
            default => throw new \LogicException("No payload for {$command} — add one."),
        };
    }
}
